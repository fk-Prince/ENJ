<?php

namespace App\Service;

use App\Enums\ActivityType;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\User;
use App\Repository\ActivityRepository;
use App\Repository\FileRepository;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityService
{
    public function __construct(
        private ActivityRepository $activityRepository,
        private FileRepository $fileRepository,
        private FileService $fileService,
        private NotificationService $notificationService,
        private QuizService $quizService,
    ) {}

    /** What is due soon in all the user's classes. Students only get what they still have to hand in, and can. */
    public function upcoming(User $user): Collection
    {
        return $this->planned($user, CourseClass::visibleTo($user)->open())->upcoming()
            ->when($user->hasRole(UserRole::Student), fn ($query) => $query->inNewestClassOf($user)->notSubmittedBy($user)
                ->where(fn ($open) => $open->where('class_activities.allow_late', true)->orWhere('class_activities.due_at', '>=', now()->utc())))
            ->orderBy('class_activities.due_at')->limit(100)->get();
    }

    /** What a student forgot to hand in, and still can. The longest overdue first. */
    public function overdue(User $student): Collection
    {
        return $this->planned($student, CourseClass::visibleTo($student)->open())->overdue()->inNewestClassOf($student)->notSubmittedBy($student)
            ->orderBy('class_activities.due_at')->limit(100)->get();
    }

    /** What students handed in and this teacher didn't grade yet, for each class. Who waits longest comes first. */
    public function toGrade(User $teacher): Collection
    {
        return $this->planned($teacher, CourseClass::visibleTo($teacher)->open())->waitingForGrade()
            ->orderBy('waiting_since')->orderBy('class_activities.class_id')->limit(100)->get();
    }

    /** Everything due between two school days, also what is over or handed in. Students get their own submission with it. */
    public function dueBetween(User $user, string $from, string $to): Collection
    {
        $zone = config('elms.timezone');

        return $this->planned($user, CourseClass::visibleTo($user))
            ->where('class_activities.due_at', '>=', Carbon::parse($from, $zone)->startOfDay()->utc())
            ->where('class_activities.due_at', '<', Carbon::parse($to, $zone)->addDay()->startOfDay()->utc())
            ->when($user->hasRole(UserRole::Student), fn ($query) => $query->with(['submissions' => fn ($own) => $own->where('student_id', $user->id)->with('file')]))
            ->orderBy('class_activities.due_at')->limit(1000)->get();
    }

    /** With what this class gets of it. */
    public function forClass(Activity $activity, ?CourseClass $class): Activity
    {
        return Activity::whereKey($activity->id)->forClass($class)->with(['lesson', 'file', 'quizQuestions', 'quizChoices'])->firstOrFail();
    }

    public function withSubmissionOf(Activity $activity, User $user): Activity
    {
        // Of the newest class that has it.
        $class = $activity->course->classes()->visibleTo($user)
            ->when($user->hasRole(UserRole::Student), fn ($query) => $query->whereHas('activities', fn ($given) => $given->whereKey($activity->id)->whereNotNull('class_activities.given_at')))
            ->first();

        return $this->forClass($activity, $class)
            ->load(Activity::workOf($user, $class?->term_id));
    }

    /**
     * Adds a section to a module of the course. Without a position, it goes to the end.
     *
     * @param  CourseClass|null  $class  Gets it too, see $plan. The other classes get it when their teacher gives it.
     */
    public function createActivity(Course $course, array $data, ?UploadedFile $file, User $user, ?CourseClass $class, array $plan): Activity
    {
        return $this->saveFor($class, ['is_given' => true, ...$plan], function () use ($course, $data, $file, $user) {
            $section = $this->prepare($course, $data, $file, $user);
            $last = (int) $course->activities()->where('lesson_id', $section['lesson_id'])->max('position');
            $activity = $this->activityRepository->create(['position' => $last + 1, ...$section, 'course_id' => $course->id, 'created_by' => $user->id]);
            $this->quizService->save($activity, $data);

            return $activity;
        });
    }

    public function updateActivity(Activity $activity, array $data, ?UploadedFile $file, User $user, ?CourseClass $class, array $plan): Activity
    {
        return $this->saveFor($class, $plan, function () use ($activity, $data, $file, $user) {
            $old = $activity->file;
            $this->activityRepository->update($activity, $this->prepare($activity->course, $data, $file, $user));
            $this->quizService->save($activity, $data);

            if ($activity->max_score === null) {
                $this->activityRepository->clearDueDates($activity);
            }
            if ($old && $activity->file_id !== $old->id) {
                $this->fileRepository->release($old);
            }

            return $activity;
        });
    }

    /** Only changes what one class gets, see PlansForClass for the keys of $plan. */
    public function schedule(CourseClass $class, Activity $activity, array $plan): Activity
    {
        return $this->saveFor($class, $plan, fn () => $activity);
    }

    /** Also removes what students handed in, in every class. */
    public function deleteActivity(Activity $activity): void
    {
        DB::transaction(function () use ($activity) {
            $file = $activity->file;
            $this->activityRepository->delete($activity);

            if ($file) {
                $this->fileRepository->release($file);
            }
        });
    }

    /** For handouts and texts. The others are finished by handing in. */
    public function finish(Activity $activity, CourseClass $class, User $student): void
    {
        abort_if($activity->max_score !== null, 422, 'Submit your work to finish this.');
        $this->activityRepository->finish($activity, $student, $class->term_id);
    }

    public function unfinish(Activity $activity, CourseClass $class, User $student): void
    {
        $this->activityRepository->unfinish($activity, $student, $class->term_id);
    }

    /** Given and planned. Students only get what is given. */
    private function planned(User $user, Builder $classes): Builder
    {
        return Activity::inClasses($classes)
            ->when($user->hasRole(UserRole::Student), fn ($query) => $query->given())
            ->with(['course', 'courseClass']);
    }

    /** Saves a section together with what one class gets of it, and tells that class when it is new for them. */
    private function saveFor(?CourseClass $class, array $plan, Closure $save): Activity
    {
        [$activity, $isNew] = DB::transaction(function () use ($class, $plan, $save) {
            $activity = $save();

            return [$activity, $class && $this->plan($class, $activity, $plan)];
        });
        if ($isNew) {
            $this->tellStudents($class, $activity);
        }

        return $this->forClass($activity, $class);
    }

    /** @return bool Whether the students of the class see it from now on. */
    private function plan(CourseClass $class, Activity $activity, array $plan): bool
    {
        $before = $this->forClass($activity, $class);
        $isGiven = (bool) ($plan['is_given'] ?? $before->isGiven());
        $dueAt = array_key_exists('due_at', $plan) ? $plan['due_at'] : $before->due_at;

        $this->activityRepository->schedule($class, $activity, [
            // Saving again keeps the day it was given.
            'given_at' => $isGiven ? $before->given_at ?? now() : null,
            'due_at' => $activity->max_score === null ? null : $dueAt,
            'allow_late' => $plan['allow_late'] ?? $before->allow_late ?? true,
        ]);

        return $isGiven && ! $before->isGiven();
    }

    private function tellStudents(CourseClass $class, Activity $activity): void
    {
        $kind = $activity->type === ActivityType::Text ? 'text' : mb_strtolower($activity->type->label());
        $this->notificationService->send($class->students()->pluck('users.id'), "New {$kind} in {$activity->course->title}: {$activity->title}");
    }

    private function prepare(Course $course, array $data, ?UploadedFile $file, User $user): array
    {
        if (isset($data['lesson_uuid'])) {
            $data['lesson_id'] = $course->lessons()->where('uuid', $data['lesson_uuid'])->value('id')
                ?? throw ValidationException::withMessages(['lesson_uuid' => 'Choose a module of this course.']);
        }
        if ($file) {
            $data['file_id'] = $this->fileService->store($file, $user)->id;
        } elseif ($data['remove_file'] ?? false) {
            $data['file_id'] = null;
        }

        return Arr::except($data, ['lesson_uuid', 'file', 'remove_file', 'questions', 'extra_answers']);
    }
}
