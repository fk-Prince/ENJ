<?php

namespace App\Models;

use App\Casts\Title;
use App\Enums\UserRole;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    use HasPublicId;

    protected $fillable = ['code', 'title', 'description', 'units', 'cover_path', 'is_active'];

    protected $attributes = ['units' => 3, 'is_active' => true];

    protected $casts = ['title' => Title::class, 'units' => 'float', 'is_active' => 'boolean'];

    /** The programs it is part of. */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class)->orderBy('name');
    }

    /** The courses someone has to pass before this one. */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'course_prerequisites', 'course_id', 'prerequisite_id')->orderBy('title');
    }

    /** Of all terms, the newest first. So the first class of a student is the one they are in now. */
    public function classes(): HasMany
    {
        return $this->hasMany(CourseClass::class)->newestFirst();
    }

    /** The students of all classes. Someone who took the course twice is in it twice. */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'enrollments', 'course_id', 'student_id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderBy('position')->orderBy('id');
    }

    /** Students see active courses they are enrolled in, teachers the ones they teach, admins all. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::SchoolAdmin, UserRole::SuperAdmin => null,
            UserRole::Teacher => $query->whereHas('classes', fn (Builder $classes) => $classes->where('teacher_id', $user->id)),
            default => $query->where('is_active', true)->whereHas('students', fn (Builder $students) => $students->whereKey($user->id)),
        };
    }

    /** A course is completed once it has lessons and the student finished all of them. */
    public function scopeCompletedBy(Builder $query, User $student, bool $completed = true): void
    {
        $unfinished = fn (Builder $lessons) => $lessons->unfinishedBy($student);

        $completed
            ? $query->has('lessons')->whereDoesntHave('lessons', $unfinished)
            : $query->where(fn (Builder $either) => $either->doesntHave('lessons')->orWhereHas('lessons', $unfinished));
    }

    /** Loads what a student's course card shows: progress, next lesson and next due activity. */
    public function scopeWithProgressOf(Builder $query, User $student): void
    {
        $query->with([
            'lessons' => fn ($lessons) => $lessons->withDoneBy($student),
            'activities' => fn ($activities) => $activities->inClasses(CourseClass::visibleTo($student)->open())->given()->upcoming()->notSubmittedBy($student)->reorder('class_activities.due_at'),
        ]);
    }
}
