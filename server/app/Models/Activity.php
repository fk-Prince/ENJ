<?php

namespace App\Models;

use App\Casts\SchoolDateTime;
use App\Casts\Title;
use App\Enums\ActivityType;
use App\Enums\UserRole;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;

/**
 * A section of a module, see ActivityType. The whole course shares it.
 * When a class gets it, and the due date, is in class_activities: forClass() and inClasses() load that with it.
 */
class Activity extends Model
{
    use HasPublicId;

    protected $fillable = ['course_id', 'lesson_id', 'file_id', 'created_by', 'type', 'title', 'instructions', 'max_score', 'max_submissions', 'time_limit', 'position'];

    private const OF_CLASS = ['activities.*', 'class_activities.class_id', 'class_activities.given_at', 'class_activities.due_at', 'class_activities.allow_late'];

    protected $attributes = ['type' => 'activity', 'max_score' => 100, 'max_submissions' => 2, 'position' => 1];

    protected $casts = [
        'type' => ActivityType::class,
        'title' => Title::class,
        'due_at' => SchoolDateTime::class,
        'max_score' => 'integer',
        'max_submissions' => 'integer',
        'time_limit' => 'integer',
        'position' => 'integer',
        'allow_late' => 'boolean',
        'given_at' => 'datetime',
        'is_finished' => 'boolean',
        'is_opened' => 'boolean',
        'score_avg' => 'float',
        'waiting_since' => 'datetime',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** The class it was loaded for, see forClass(). */
    public function courseClass(): BelongsTo
    {
        return $this->belongsTo(CourseClass::class, 'class_id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** Who added it. Null when that account is gone. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Personel::class, 'created_by', 'user_id');
    }

    /** The PDF or other file students get with it. */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function quizQuestions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    /** Of all questions of the quiz, and the extra wrong answers. */
    public function quizChoices(): HasMany
    {
        return $this->hasMany(QuizChoice::class)->orderBy('position');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** Files students saved to submit later. */
    public function drafts(): HasMany
    {
        return $this->hasMany(SubmissionDraft::class);
    }

    /** Students who are answering a quiz with a time limit. */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /** What to load of a student's own work, with() or load(). Without it, the resources leave it out. */
    public static function workOf(User $student, ?int $termId): array
    {
        $own = fn (array $with) => fn (HasMany $work) => $work->where('student_id', $student->id)->where('term_id', $termId)->with($with);

        return ['submissions' => $own(['file', 'versions.file', 'quizAnswers']), 'drafts' => $own(['file']), 'quizAttempts' => $own([])];
    }

    /** How often a student can hand in work. Only activities, laboratory exercises and task performances can have more than one. */
    public function submissionsAllowed(): int
    {
        return $this->type->allowsMoreSubmissions() ? $this->max_submissions : 1;
    }

    /** Students who finished it, for parts without a score. The others are finished by handing in. */
    public function finishers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'activity_completions', 'activity_id', 'student_id')->withPivot('completed_at', 'term_id');
    }

    /** People who opened it, finished or not. */
    public function views(): HasMany
    {
        return $this->hasMany(CourseView::class);
    }

    /** Added by a super admin: every class of the course has it, and nobody else changes or removes it. */
    public function isDefault(): bool
    {
        return $this->loadMissing('creator')->creator?->role === UserRole::SuperAdmin;
    }

    public function scopeDefault(Builder $query): void
    {
        $query->whereHas('creator', fn (Builder $creator) => $creator->where('role', UserRole::SuperAdmin));
    }

    /** Not yet: the teacher is still preparing it, and students don't see it. */
    public function isGiven(): bool
    {
        return $this->given_at !== null;
    }

    public function isClosed(): bool
    {
        return ! $this->allow_late && $this->due_at?->isPast();
    }

    /** With what this class gets of it. That is empty when the class doesn't have it. */
    public function scopeForClass(Builder $query, ?CourseClass $class): void
    {
        $query->select(self::OF_CLASS)->leftJoin('class_activities', fn (JoinClause $join) => $join
            ->on('class_activities.activity_id', 'activities.id')->where('class_activities.class_id', $class?->id));
    }

    /**
     * Only what these classes have. It comes once for each class.
     *
     * @param  Builder<CourseClass>  $classes
     */
    public function scopeInClasses(Builder $query, Builder $classes): void
    {
        $query->select(self::OF_CLASS)->join('class_activities', 'class_activities.activity_id', 'activities.id')
            ->whereIn('class_activities.class_id', $classes->select('classes.id'));
    }

    /** What students can see. After forClass() or inClasses(). */
    public function scopeGiven(Builder $query): void
    {
        $query->whereNotNull('class_activities.given_at');
    }

    /** Given to a class this student is or was in. For how far they are now, see currentFor(). */
    public function scopeGivenTo(Builder $query, User $student, string $enrollments = 'enrollments'): void
    {
        $query->whereExists(fn (QueryBuilder $given) => $given->from('class_activities')
            ->join($enrollments, "{$enrollments}.class_id", 'class_activities.class_id')
            ->whereColumn('class_activities.activity_id', 'activities.id')
            ->where("{$enrollments}.student_id", $student->id)->whereNotNull('class_activities.given_at'));
    }

    /** Only their newest class counts when they take the course again. */
    public function scopeCurrentFor(Builder $query, User $student): void
    {
        $this->scopeGivenTo($query, $student, 'current_enrollments');
    }

    /** Due today (school time) or later. After forClass() or inClasses(). */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where('class_activities.due_at', '>=', now(config('elms.timezone'))->startOfDay()->utc());
    }

    /** Due before today, and still accepted. After forClass() or inClasses(). */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('class_activities.due_at', '<', now(config('elms.timezone'))->startOfDay()->utc())->where('class_activities.allow_late', true);
    }

    /** With how many students of the class wait for a grade, and since when. Without the ones where nobody does. After inClasses(). */
    public function scopeWaitingForGrade(Builder $query): void
    {
        $waiting = fn (Builder $submissions) => $submissions->whereNull('graded_at')
            ->whereHas('student', fn (Builder $student) => $student->where('is_active', true))->whereExists(fn (QueryBuilder $enrolled) => $enrolled->from('enrollments')
            ->whereColumn('enrollments.student_id', 'submissions.student_id')->whereColumn('enrollments.term_id', 'submissions.term_id')
            ->whereColumn('enrollments.class_id', 'class_activities.class_id'));
        $query->whereHas('submissions', $waiting)
            ->withCount(['submissions as waiting_count' => $waiting])->withMin(['submissions as waiting_since' => $waiting], 'submitted_at');
    }

    /** Only of the class where they can work now, when they take the course again. After inClasses(). */
    public function scopeInNewestClassOf(Builder $query, User $student): void
    {
        $query->whereExists(fn (QueryBuilder $now) => $now->from('current_enrollments')
            ->where('current_enrollments.student_id', $student->id)->whereColumn('current_enrollments.class_id', 'class_activities.class_id'));
    }

    /** Not in the term of the class. After inClasses(). */
    public function scopeNotSubmittedBy(Builder $query, User $student): void
    {
        $query->whereDoesntHave('submissions', fn (Builder $submissions) => $submissions->where('student_id', $student->id)
            ->where('submissions.term_id', CourseClass::select('term_id')->whereColumn('classes.id', 'class_activities.class_id')));
    }

    /** In the term of their newest class. */
    public function scopeDoneBy(Builder $query, User $student, bool $done = true): void
    {
        $term = fn (QueryBuilder $now) => $now->from('current_enrollments')->select('term_id')
            ->where('student_id', $student->id)->whereColumn('course_id', 'activities.course_id');
        $query->where(fn (Builder $either) => $either
            ->whereHas('submissions', fn (Builder $submissions) => $submissions->where('student_id', $student->id)->where('submissions.term_id', $term))
            ->orWhereHas('finishers', fn (Builder $users) => $users->whereKey($student->id)->where('activity_completions.term_id', $term)), boolean: $done ? 'and' : 'and not');
    }
}
