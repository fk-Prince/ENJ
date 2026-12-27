<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One class of a course in one term, known by its class code. It has its own teacher and students, and gets sections of the course when its teacher gives them. */
class CourseClass extends Model
{
    use BelongsToSchool, HasPublicId;

    protected $table = 'classes';

    protected $fillable = ['course_id', 'term_id', 'school_id', 'code', 'teacher_id', 'max_students'];

    protected $attributes = ['teacher_id' => null, 'max_students' => null];

    protected $casts = ['max_students' => 'integer'];

    // Needed to know whether it is still open.
    protected $with = ['term'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** When it meets, from Monday on. */
    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class, 'class_id')->orderBy('day')->orderBy('starts_at');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'enrollments', 'class_id', 'student_id')->withPivot('enrolled_at');
    }

    /** The sections this class gets, given or still planned. */
    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'class_activities', 'class_id', 'activity_id')->withPivot('given_at', 'due_at', 'allow_late');
    }

    /** Like "Introduction to Computing 1A", for messages. */
    public function fullName(): string
    {
        return "{$this->course->title} {$this->code}";
    }

    public function scopeNewestTermFirst(Builder $query): void
    {
        $query->orderByDesc(Term::select('starts_on')->whereColumn('terms.id', 'classes.term_id'))->orderByDesc('classes.term_id');
    }

    public function scopeNewestFirst(Builder $query): void
    {
        $this->scopeNewestTermFirst($query);
        $query->orderBy('classes.code');
    }

    /** In a term that is still open. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas('term', fn (Builder $term) => $term->where('is_open', true));
    }

    /** For things that other people's classes still need. */
    public function scopeNotManagedBy(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::SuperAdmin => $query->whereRaw('false'),
            UserRole::SchoolAdmin => $query->whereNotIn('classes.school_id', $user->schoolIds()),
            default => $query->where(fn (Builder $class) => $class->whereNull('teacher_id')->orWhere('teacher_id', '!=', $user->id)),
        };
    }

    /** Students see the classes they are in while the course is active, teachers the ones they teach, the office those of its schools. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::SuperAdmin => null,
            UserRole::SchoolAdmin, UserRole::SchoolRegistrar => $query->whereIn('classes.school_id', $user->schoolIds()),
            UserRole::Teacher => $query->where('teacher_id', $user->id),
            default => $query->whereHas('course', fn (Builder $course) => $course->where('is_active', true))
                ->whereHas('students', fn (Builder $students) => $students->whereKey($user->id)),
        };
    }
}
