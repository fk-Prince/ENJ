<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Guard\ProfileGuard;
use App\Models\Award;
use App\Models\Course;
use App\Models\Group;
use App\Models\User;
use App\Repository\UserRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The page of one person: /users/{uuid} on the website. */
class ProfileService
{
    /** An open page of the website asks for news every minute, so after this long nobody is there anymore. */
    private const ONLINE_MINUTES = 3;

    public function __construct(private UserRepository $userRepository, private PhotoService $photoService, private SecurityLogService $securityLogService) {}

    /** Someone who may not see everything only gets the courses and groups they share. */
    public function details(User $person, User $viewer): array
    {
        $all = ProfileGuard::canViewAll($viewer, $person);

        return [
            'person' => $person,
            'is_online' => $person->is($viewer) || $this->isOnline($person),
            'can_view_all' => $all,
            'courses' => $this->courses($person, $all ? null : $viewer),
            'groups' => $this->groups($person, $all ? null : $viewer),
            'awards' => $all ? Award::with(['student', 'course'])->where('student_id', $person->id)->latest('id')->get() : collect(),
            'parents' => $all ? $person->guardians()->orderBy('last_name')->get() : collect(),
            'children' => $all ? $person->children()->orderBy('last_name')->get() : collect(),
        ];
    }

    private function isOnline(User $person): bool
    {
        return DB::table(config('session.table'))->where('user_id', $person->id)
            ->where('last_activity', '>=', now()->subMinutes(self::ONLINE_MINUTES)->timestamp)->exists();
    }

    public function updateOwn(User $user, array $data): User
    {
        if (array_key_exists('about', $data)) {
            $this->userRepository->update($user, Arr::only($data, 'about'));
        }
        if (isset($data['photo'])) {
            $this->photoService->change($user, $data['photo']->get(), $data['photo']->extension());
        }

        return $user;
    }

    public function updateSettings(User $user, array $settings): User
    {
        $this->userRepository->changeSettings($user, $settings);

        return $user;
    }

    /** Logs someone out on every device. */
    public function logOutEverywhere(User $user, User $by): void
    {
        abort_if($user->is($by), 422, 'Use Log out in the menu to log yourself out.');
        $this->userRepository->endSessions($user);
        $this->securityLogService->record('Logged out by an admin', $user);
    }

    private function courses(User $person, ?User $sharedWith): Collection
    {
        return Course::where('is_active', true)
            ->with(['classes' => fn ($classes) => $classes->with('teacher')->where(fn ($class) => $class
                ->where('teacher_id', $person->id)
                ->orWhereHas('students', fn ($students) => $students->whereKey($person->id)))])
            ->where(fn ($course) => $course
                ->whereHas('classes', fn ($classes) => $classes->where('teacher_id', $person->id))
                ->orWhereHas('students', fn ($students) => $students->whereKey($person->id)))
            ->when($sharedWith, fn ($query) => $query->where(fn ($course) => $course
                ->whereHas('classes', fn ($classes) => $classes->where('teacher_id', $sharedWith->id))
                ->orWhereHas('students', fn ($students) => $students->whereKey($sharedWith->id))))
            // How far someone is, is only for those who may see everything.
            ->when(! $sharedWith && $person->hasRole(UserRole::Student), fn ($query) => $query->withProgressOf($person))
            ->orderBy('title')->get();
    }

    private function groups(User $person, ?User $sharedWith): Collection
    {
        return Group::where('is_active', true)->withCount('members')->with('school')
            ->whereHas('members', fn ($members) => $members->whereKey($person->id))
            ->when($sharedWith, fn ($query) => $query->whereHas('members', fn ($members) => $members->whereKey($sharedWith->id)))
            ->orderBy('name')->get();
    }
}
