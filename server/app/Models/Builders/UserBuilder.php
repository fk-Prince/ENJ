<?php

namespace App\Models\Builders;

use App\Enums\UserRole;
use App\Models\CourseClass;
use App\Models\Friendship;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ways to look people up, like User::search('ana')->withRole(UserRole::Student).
 *
 * @extends Builder<User>
 */
class UserBuilder extends Builder
{
    /** Active students who share at least one class with the given student. */
    public function classmatesOf(User $student): static
    {
        return $this->whereKeyNot($student->id)
            ->where('is_active', true)
            ->whereHas('classes', fn (Builder $classes) => $classes->whereIn('classes.id', $student->classes()->select('classes.id')));
    }

    /** The accounts someone of the office may see and change. Parents belong to the school of their children. */
    public function managedBy(User $office): static
    {
        if ($office->hasRole(UserRole::SuperAdmin)) {
            return $this;
        }

        $schools = $office->schoolIds();
        $inSchool = fn (Builder $student) => $student->whereIn('school_id', $schools);

        return match (true) {
            $office->isOffice() => $this->where(fn (Builder $any) => $any
                ->whereHas('student', $inSchool)
                ->orWhere(fn (self $parent) => $parent->withRole(UserRole::Parent)->where(fn (Builder $family) => $family->doesntHave('children')->orWhereHas('children.student', $inSchool)))
                ->when($office->hasRole(UserRole::SchoolAdmin), fn (Builder $staff) => $staff
                    ->orWhereHas('personel', fn (Builder $personel) => $personel->where('role', UserRole::Teacher)->whereHas('schools', fn (Builder $school) => $school->whereKey($schools))))),
            default => $this->whereRaw('false'),
        };
    }

    /** Active people someone knows from school: they may see each other's profile and write messages. */
    public function contactsOf(User $user): static
    {
        $this->whereKeyNot($user->id)->where('is_active', true);
        if ($user->hasRole(UserRole::SuperAdmin)) {
            return $this;
        }

        // Parents belong to the schools of their children.
        $schools = $user->schoolIds() ?: Student::whereIn('user_id', $user->children()->select('users.id'))->pluck('school_id')->all();
        $ofSchool = fn (Builder $student) => $student->whereIn('school_id', $schools);
        $worksThere = fn (Builder $personel) => $personel->where(fn (Builder $either) => $either
            ->where('role', UserRole::SuperAdmin)->orWhereHas('schools', fn (Builder $school) => $school->whereKey($schools)));
        if ($user->isOffice()) {
            return $this->where(fn (Builder $any) => $any
                ->whereHas('student', $ofSchool)
                ->orWhereHas('personel', $worksThere)
                ->orWhereHas('children.student', $ofSchool));
        }

        $active = fn (Builder $course) => $course->where('is_active', true);
        $myClasses = CourseClass::whereHas('course', $active)->where(fn (Builder $class) => $class
            ->where('teacher_id', $user->id)
            ->orWhereHas('students', fn (Builder $students) => $students->whereKey($user->id)))->select('classes.id');
        $me = fn (Builder $people) => $people->whereKey($user->id);

        return $this->where(fn (Builder $any) => $any
            ->whereHas('personel', fn (Builder $personel) => $worksThere($personel->whereIn('role', UserRole::OFFICE)))
            ->orWhereHas('classes', fn (Builder $classes) => $classes->whereIn('classes.id', $myClasses))
            ->orWhereHas('taughtClasses', fn (Builder $classes) => $classes->whereIn('classes.id', $myClasses))
            ->orWhereHas('guardians', $me)
            ->orWhereHas('children', $me)
            // Parents and the teachers of their children.
            ->orWhereHas('children.classes', fn (Builder $classes) => $classes->where('teacher_id', $user->id)->whereHas('course', $active))
            ->orWhereHas('taughtClasses', fn (Builder $classes) => $classes->whereHas('course', $active)->whereHas('students.guardians', $me))
            ->orWhereHas('groups', fn (Builder $groups) => $groups->where('is_active', true)->whereHas('members', $me))
            ->orWhereIn('users.id', Friendship::where('requester_id', $user->id)->whereNotNull('accepted_at')->select('addressee_id'))
            ->orWhereIn('users.id', Friendship::where('addressee_id', $user->id)->whereNotNull('accepted_at')->select('requester_id')));
    }

    public function withRole(UserRole $role): static
    {
        return match ($role) {
            UserRole::Student => $this->has('student'),
            UserRole::Parent => $this->doesntHave('student')->doesntHave('personel'),
            default => $this->whereHas('personel', fn (Builder $personel) => $personel->where('role', $role)),
        };
    }

    /** Students who are in no class of this term. */
    public function withoutClassIn(Term $term): static
    {
        return $this->has('student')->whereDoesntHave('classes', fn (Builder $classes) => $classes->where('classes.term_id', $term->id));
    }

    /** The numbers of students and staff are only for the office, so nobody else can find someone by theirs. The dashes can be left out. */
    public function search(?string $text, bool $withNumber = false): static
    {
        foreach (preg_split('/\s+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $number = str_replace('-', '', $like);
            $this->where(fn (Builder $any) => $any
                ->whereLike('first_name', $like)
                ->orWhereLike('last_name', $like)
                ->orWhereLike('email', $like)
                ->when($withNumber && $number !== '%%', fn (Builder $either) => $either
                    ->orWhereHas('student', fn (Builder $student) => $student->whereRaw("replace(student_number, '-', '') like ?", [$number]))
                    ->orWhereHas('personel', fn (Builder $personel) => $personel->whereRaw("replace(employee_number, '-', '') like ?", [$number]))));
        }

        return $this;
    }
}
