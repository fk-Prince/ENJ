<?php

namespace App\Http\Requests;

use App\Enums\ActivityType;
use App\Guard\ActivityGuard;
use App\Guard\CourseGuard;
use App\Http\Requests\Concerns\HasQuiz;
use App\Http\Requests\Concerns\PlansForClass;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\SubmissionVersion;
use App\Service\FileService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** For adding and changing a part of a module. */
class SaveActivityRequest extends FormRequest
{
    use HasQuiz, PlansForClass;

    /** Admins and the teachers of the course add sections. Afterwards, see ActivityGuard::canEdit. */
    public function authorize(): bool
    {
        return CourseGuard::canManage($this->user(), $this->course())
            && (! $this->activity() || ActivityGuard::canEdit($this->user(), $this->activity()));
    }

    /** The class that gets it right away, if the request has one. */
    public function courseClass(): ?CourseClass
    {
        return is_string($this->input('class_uuid')) && Str::isUuid($this->input('class_uuid')) ? $this->course()->classes()->visibleTo($this->user())->firstWhere('uuid', $this->input('class_uuid')) : null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->type()->isQuiz()) {
            $this->fillQuizScore(! $this->activity());
        }
    }

    public function rules(): array
    {
        $hasScore = $this->hasScore();

        return [
            'type' => ['sometimes', 'required', Rule::enum(ActivityType::class)],
            'title' => [$this->activity() ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'instructions' => ['nullable', 'string', 'max:60000'],
            'lesson_uuid' => [$this->activity() ? 'sometimes' : 'required', 'required', 'uuid'],
            'max_score' => $hasScore ? ['sometimes', 'required', 'integer', 'min:1', 'max:999'] : ['nullable'],
            'max_submissions' => $this->type()->allowsMoreSubmissions() ? ['sometimes', 'required', 'integer', 'min:1', 'max:10'] : ['exclude'],
            // In minutes. Empty for no limit.
            'time_limit' => $this->type()->isQuiz() ? ['sometimes', 'nullable', 'integer', 'min:1', 'max:1440'] : ['exclude'],
            'class_uuid' => ['nullable', 'uuid'],
            ...$this->planRules(),
            ...($this->type()->isQuiz() ? $this->quizRules($this->type(), ! $this->activity()) : []),
            'position' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
            'file' => ['sometimes', ...FileService::rules()],
            'remove_file' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $activity = $this->activity();
            $type = $this->type();
            $hasText = $this->filled('instructions') || (! $this->has('instructions') && $activity?->instructions);
            $hasFile = $this->hasFile('file') || ($activity?->file_id && ! $this->boolean('remove_file'));

            if ($type === ActivityType::Text && ! $hasText) {
                $validator->errors()->add('instructions', 'Write the text.');
            }
            if ($type === ActivityType::Handout && ! $hasText && ! $hasFile && ! $validator->errors()->has('file')) {
                $validator->errors()->add('file', 'Add a PDF or another file, or write a text.');
            }
            if ($this->filled('class_uuid')) {
                $class = $this->courseClass();
                $class ? $this->checkPlan($validator, $class, $activity, $this->hasScore()) : $validator->errors()->add('class_uuid', 'Choose a class of this course.');
            }
            if ($activity && $type !== $activity->type && ($type->isQuiz() || $activity->type->isQuiz())) {
                $validator->errors()->add('type', "The type of a quiz can't change, and other sections can't become a quiz. Add a new section instead.");
            } elseif ($type->isQuiz()) {
                $this->checkQuiz($validator, $type, $activity);
            }
            if (! $activity) {
                return;
            }
            // Grades that were given must keep their meaning.
            if (! $this->hasScore() && $activity->submissions()->exists()) {
                $validator->errors()->add($type === ActivityType::Text ? 'max_score' : 'type', 'Students already submitted work for this, so it needs a highest score.');
            }
            $best = max((float) $activity->submissions()->max('score'), (float) SubmissionVersion::whereRelation('submission', 'activity_id', $activity->id)->max('score'));
            if (is_numeric($this->input('max_score')) && $this->input('max_score') < $best) {
                $validator->errors()->add('max_score', "A student already has a score of {$best}. Enter {$best} or more.");
            }
        }];
    }

    /** The section itself, for all classes. Without a highest score there is nothing to hand in. */
    public function details(): array
    {
        return [...Arr::except($this->validated(), ['class_uuid', 'is_given', 'due_at', 'allow_late']), ...($this->hasScore() ? [] : ['max_score' => null])];
    }

    private function hasScore(): bool
    {
        $type = $this->type();

        return $type->needsScore()
            || ($type === ActivityType::Text && ($this->has('max_score') ? $this->filled('max_score') : $this->activity() && $this->activity()->max_score !== null));
    }

    private function type(): ActivityType
    {
        $type = $this->input('type');

        return (is_string($type) ? ActivityType::tryFrom($type) : null) ?? $this->activity()?->type ?? ActivityType::Activity;
    }

    private function course(): Course
    {
        return $this->route('course') ?? $this->activity()->course;
    }

    private function activity(): ?Activity
    {
        return $this->route('activity');
    }
}
