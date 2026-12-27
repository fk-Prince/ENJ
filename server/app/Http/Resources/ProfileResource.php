<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Guard\ProfileGuard;
use App\Guard\UserGuard;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The array from ProfileService::details. */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $person = $this->resource['person'];
        $schools = $this->schoolsOf($person);

        return [
            'uuid' => $person->uuid,
            'name' => $person->name,
            'first_name' => $person->first_name,
            'initials' => $person->initials,
            'photo_url' => app(ImageStorage::class)->url($person->photo_path),
            'role' => $person->role,
            'detail' => $person->detail(),
            'about' => $person->about,
            'is_online' => $this->resource['is_online'],
            'can_manage' => UserGuard::canManage($request->user(), $person),
            'can_view_all' => $this->resource['can_view_all'],
            'social' => array_filter(Settings::get($person, 'social')) ?: (object) [],
            'can_view_photos' => ProfileGuard::canViewPart($request->user(), $person, 'show_photos'),
            'can_view_portfolio' => ProfileGuard::canViewPart($request->user(), $person, 'show_portfolio'),
            'can_view_friends' => $person->hasRole(UserRole::Student) && ProfileGuard::canViewFriends($request->user(), $person),
            'courses' => $this->resource['courses']->map(fn (Course $course) => $this->course($course))->all(),
            'groups' => GroupResource::collection($this->resource['groups']),
            $this->mergeWhen($this->resource['can_view_all'], fn () => [
                'school' => $schools[0] ?? null,
                'schools' => $schools,
                'email' => $person->email,
                'is_active' => $person->is_active,
                'joined_at' => $person->created_at,
                'last_login_at' => $person->last_login_at,
                'student_number' => $person->student?->student_number,
                'awards' => AwardResource::collection($this->resource['awards']),
                'parents' => PersonResource::collection($this->resource['parents']),
                'children' => PersonResource::collection($this->resource['children']),
            ]),
        ];
    }

    /** Staff can have several, a student has one. */
    private function schoolsOf(User $person): array
    {
        $schools = $person->personel ? $person->personel->schools : collect([$person->student?->loadMissing('school')->school])->filter();

        return $schools->map(fn (School $school) => $school->only(['uuid', 'name', 'code']))->values()->all();
    }

    private function course(Course $course): array
    {
        return [
            ...CourseResource::brief($course),
            'code' => $course->code,
            'classes' => ClassResource::collection($course->classes),
            ...($course->relationLoaded('lessons') ? [
                'lessons_total' => $course->lessons->count(),
                'lessons_done' => $course->lessons->where('is_finished', true)->count(),
                'is_completed' => $course->lessons->isNotEmpty() && $course->lessons->every('is_finished', true),
            ] : []),
        ];
    }
}
