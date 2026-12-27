<?php

namespace App\Repository;

use App\Models\Group;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<Group> */
class GroupRepository extends BaseRepository
{
    protected function model(): string
    {
        return Group::class;
    }

    /**
     * @param  iterable<int>  $userIds  Everyone who should be in the group. Others are taken out.
     * @return array<int> The people who were not in it yet.
     */
    public function setMembers(Group $group, iterable $userIds): array
    {
        return $group->members()->sync($userIds)['attached'];
    }

    /**
     * Whoever is in it already stays.
     *
     * @param  Collection<int, int>  $userIds
     * @return Collection<int, int> The people who were not in it yet.
     */
    public function addMembers(Group $group, Collection $userIds): Collection
    {
        $new = $userIds->diff($group->members()->pluck('users.id'))->values();
        DB::table('group_members')->insertOrIgnore($new->map(fn (int $id) => ['group_id' => $group->id, 'user_id' => $id])->all());

        return $new;
    }
}
