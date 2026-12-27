<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\Group;
use App\Models\School;
use App\Models\User;
use App\Repository\GroupRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupService
{
    public function __construct(private GroupRepository $groupRepository, private NotificationService $notificationService, private SchoolService $schoolService) {}

    /** The office sees the groups of its schools and those of all schools, others the active groups they are in. */
    public function listGroup(User $user): Collection
    {
        return Group::withCount('members')->with('school')
            ->when($user->isOffice() && ! $user->hasRole(UserRole::SuperAdmin), fn ($query) => $query
                ->where(fn ($group) => $group->whereNull('school_id')->orWhereIn('school_id', $user->schoolIds())))
            ->when(! $user->isOffice(), fn ($query) => $query
                ->where('is_active', true)
                ->whereHas('members', fn ($members) => $members->whereKey($user->id)))
            ->orderBy('name')->get();
    }

    public function withMembers(Group $group): Group
    {
        return $group->loadCount('members')->load(['school', 'members' => fn ($members) => $members->orderBy('last_name')->orderBy('first_name')]);
    }

    public function createGroup(array $data, User $by): Group
    {
        return $this->save(['school_uuid' => $this->onlySchool(), ...$data], $by, null, fn (array $fields) => $this->groupRepository->create($fields));
    }

    public function updateGroup(Group $group, array $data, User $by): Group
    {
        return $this->save($data, $by, $group, fn (array $fields) => $this->groupRepository->update($group, $fields));
    }

    /** With one school there is nothing to choose. With more, a group is for all of them unless one is chosen. */
    private function onlySchool(): ?string
    {
        $uuids = School::limit(2)->pluck('uuid');

        return $uuids->count() === 1 ? $uuids->first() : null;
    }

    private function save(array $data, User $by, ?Group $before, callable $store): Group
    {
        if (array_key_exists('school_uuid', $data)) {
            // Without a school it is a group for all schools, which only super admins make.
            $data['school_id'] = $data['school_uuid'] || ! $by->hasRole(UserRole::SuperAdmin) ? $this->schoolService->idFor($by, $data['school_uuid']) : null;
        }
        $this->checkName($data, $before);

        [$group, $added] = DB::transaction(function () use ($data, $by, $store) {
            $group = $store(Arr::except($data, ['member_uuids', 'school_uuid']));

            return [$group, isset($data['member_uuids']) ? $this->groupRepository->setMembers($group, $this->idsOf($data['member_uuids'], $group, $by)) : []];
        });
        $this->notificationService->send($added, "You are now in the group {$group->name}");

        return $this->withMembers($group);
    }

    /** Two schools may both have a group with the same name. */
    private function checkName(array $data, ?Group $before): void
    {
        $name = $data['name'] ?? $before->name;
        $schoolId = array_key_exists('school_id', $data) ? $data['school_id'] : $before->school_id;

        if (Group::where('name', $name)->where('school_id', $schoolId)->whereKeyNot($before?->id ?? 0)->exists()) {
            throw ValidationException::withMessages(['name' => 'There is already a group with this name. Use another name.']);
        }
    }

    /** People this person knows, and whoever is in the group already. */
    private function idsOf(array $uuids, Group $group, User $by): Collection
    {
        $ids = User::whereIn('uuid', $uuids)
            ->where(fn ($either) => $either->whereIn('users.id', User::contactsOf($by)->select('users.id'))->orWhere('users.id', $by->id)
                ->orWhereHas('groups', fn ($groups) => $groups->whereKey($group->id)))
            ->pluck('id');

        if ($ids->count() !== count($uuids)) {
            throw ValidationException::withMessages(['member_uuids' => 'Some of these accounts do not exist.']);
        }

        return $ids;
    }
}
