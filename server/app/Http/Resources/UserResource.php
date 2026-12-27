<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Guard\LoginGuard;
use App\Guard\UserGuard;
use App\Service\DocumentService;
use App\Service\PlaceService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** A full account: for the logged-in user and for the office. */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $schools = self::brief($this->personel ? $this->personel->schools : collect([$this->student?->loadMissing('school')->school])->filter());

        return [
            'uuid' => $this->uuid,
            'role' => $this->role,
            'name' => $this->name,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'suffix' => $this->suffix,
            'initials' => $this->initials,
            'photo_url' => app(ImageStorage::class)->url($this->photo_path),
            'detail' => $this->detail(),
            'email' => $this->email,
            'about' => $this->about,
            'is_active' => $this->is_active,
            'settings' => $this->when((bool) $request->user()?->is($this->resource), fn () => Settings::of($this->resource)),
            'must_change_password' => $this->when((bool) $request->user()?->is($this->resource), $this->must_change_password),
            'school' => $schools[0] ?? null,
            'last_login_at' => $this->last_login_at,
            $this->mergeWhen($this->hasRole(UserRole::Student), fn () => [
                'student_number' => $this->student->student_number,
                'level' => $this->student->level,
                'year_level' => $this->student->year_level,
            ]),
            $this->mergeWhen($this->personel !== null, fn () => [
                'employee_number' => $this->personel->employee_number,
                'login_id' => $this->login_id,
                'position' => $this->personel->position,
                'schools' => $schools,
            ]),
            $this->mergeWhen($this->personel !== null && $request->user() && UserGuard::canSeeStaffDetails($request->user()), fn () => [
                'has_password' => $this->password !== null,
                'uses_password' => LoginGuard::canUsePassword($this->resource),
                'can_change_login' => UserGuard::canChangeLogin($request->user(), $this->resource),
                ...$this->personel->only(['phone', 'emergency_name', 'emergency_relationship', 'emergency_phone', 'employment_type', 'education', 'specialization']),
                'current_address' => PlaceService::address($this->personel->current_address),
                'permanent_address' => PlaceService::address($this->personel->permanent_address),
                'birth_date' => $this->personel->birth_date?->toDateString(),
                'hired_on' => $this->personel->hired_on?->toDateString(),
                'certificates' => $this->personel->certificates ?? [],
                'programs' => self::brief($this->personel->loadMissing('programs')->programs),
                'documents' => DocumentService::forList($this->personel->documents),
            ]),
        ];
    }

    /** Of schools or programs. */
    private static function brief(Collection $items): array
    {
        return $items->map(fn ($item) => $item->only(['uuid', 'name', 'code']))->values()->all();
    }
}
