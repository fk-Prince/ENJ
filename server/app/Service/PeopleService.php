<?php

namespace App\Service;

use App\Models\Friendship;
use App\Models\User;
use App\Repository\FriendshipRepository;
use App\Support\Settings;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The Users page of a student: friends, teachers and parents. */
class PeopleService
{
    public function __construct(private FriendshipRepository $friendshipRepository, private NotificationService $notificationService) {}

    public function friends(User $student): Collection
    {
        return $this->friendshipsOf($student)->whereNotNull('accepted_at')->get();
    }

    /** Requests waiting for this student's answer. */
    public function requests(User $student): Collection
    {
        return $this->friendshipsOf($student)->whereNull('accepted_at')->where('addressee_id', $student->id)->get();
    }

    public function classmates(User $student, ?string $search): Collection
    {
        return User::classmatesOf($student)->search($search)
            ->where(fn ($person) => $person->whereNull('settings->privacy->listed')->orWhere('settings->privacy->listed', true))
            ->with(['courses' => $this->sharedWith($student)])
            ->orderBy('last_name')->orderBy('first_name')->limit(100)->get();
    }

    public function teachers(User $student): Collection
    {
        $myClasses = fn ($classes) => $classes->whereIn('classes.id', $student->classes()->select('classes.id'));

        return User::whereHas('taughtClasses', $myClasses)->with(['taughtCourses' => $myClasses])
            ->orderBy('last_name')->get();
    }

    public function parents(User $student): Collection
    {
        return $student->guardians()->orderBy('last_name')->get();
    }

    public function sendRequest(User $student, string $classmateUuid): Friendship
    {
        $classmate = User::classmatesOf($student)->where('uuid', $classmateUuid)->first();
        abort_unless($classmate, 422, 'You can only add classmates.');

        abort_unless(Settings::get($classmate, 'privacy.friend_requests'), 422, "{$classmate->name} isn't taking friend requests.");

        $friendship = DB::transaction(function () use ($student, $classmate) {
            // Lock both people in the same order, so two requests at once can't create a pair twice.
            User::whereKey([$student->id, $classmate->id])->orderBy('id')->lockForUpdate()->get();
            abort_if(Friendship::involving($student)->involving($classmate)->exists(), 409, 'You are already friends, or a request is waiting.');

            return $this->friendshipRepository->create(['requester_id' => $student->id, 'addressee_id' => $classmate->id]);
        });
        $this->notificationService->send([$classmate->id], 'Wants to be your friend');

        return $friendship;
    }

    public function accept(Friendship $friendship, User $student): void
    {
        if (! $friendship->accepted_at) {
            $this->friendshipRepository->update($friendship, ['accepted_at' => now()]);
            $this->notificationService->send([$friendship->requester_id], 'Accepted your friend request');
        }
    }

    /** Declines a request, takes back your own, or ends the friendship. */
    public function remove(Friendship $friendship): void
    {
        $this->friendshipRepository->delete($friendship);
    }

    private function friendshipsOf(User $student)
    {
        $withCourses = fn ($person) => $person->with(['courses' => $this->sharedWith($student)]);

        return Friendship::involving($student)->with(['requester' => $withCourses, 'addressee' => $withCourses])->latest('id');
    }

    /** Limits a course list to the courses this student is enrolled in. */
    private function sharedWith(User $student): Closure
    {
        return fn ($courses) => $courses->whereIn('courses.id', $student->courses()->select('courses.id'));
    }
}
