<?php

namespace App\Http\Requests;

use App\Enums\SchoolLevel;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Service\DocumentService;
use App\Service\PlaceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** For adding and changing a school. Only super admins reach it, see routes/api.php. */
class SaveSchoolRequest extends FormRequest
{
    /** What each step of the form asks, see CheckSchoolRequest. */
    public const STEPS = [
        'basics' => ['name', 'code', 'status', 'levels', 'levels.*', 'uses_enj_logo'],
        'location' => ['province', 'city', 'barangay', 'street', 'zip_code', 'latitude', 'longitude', 'phone', 'email', 'head_uuid'],
        'facilities' => ['floors_count', 'floor_area', 'rooms_count', 'capacity', 'building', 'lease_ends_on'],
        'legal' => ['deped_school_id', 'permit_number', 'permit_expires_on'],
    ];

    public function rules(): array
    {
        /** @var School|null $school */
        $school = $this->route('school');
        $required = $school ? ['sometimes', 'required'] : ['required'];
        // The three belong together, so changing one means sending all of them.
        $place = ! $school || $this->hasAny(['province', 'city', 'barangay']) ? ['required'] : ['sometimes'];

        // "Far School" and "far school" are the same.
        $isFree = fn (string $attribute, mixed $value, \Closure $fail) => is_string($value) && School::whereRaw("lower({$attribute}) = lower(?)", [$value])->when($school, fn ($query) => $query->whereKeyNot($school->id))->exists()
            ? $fail('validation.unique')->translate() : null;

        return [
            'name' => [...$required, 'string', 'max:150', $isFree],
            'code' => [...$required, 'string', 'max:20', $isFree],
            'status' => [...$required, Rule::enum(SchoolStatus::class)],
            'levels' => [...$required, 'array', 'list'],
            'levels.*' => ['distinct', Rule::enum(SchoolLevel::class)],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'uses_enj_logo' => ['sometimes', 'boolean'],

            ...app(PlaceService::class)->rules($place, $this->input('province'), $this->input('city')),
            'latitude' => ['nullable', 'present_with:longitude', 'required_with:longitude', 'numeric', 'between:4,22'],
            'longitude' => ['nullable', 'present_with:latitude', 'required_with:latitude', 'numeric', 'between:116,127'],
            'phone' => [...$required, 'string', 'max:30', new PhoneNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'head_uuid' => ['bail', 'nullable', 'uuid', fn (string $attribute, mixed $value, \Closure $fail) => $this->headId($value) ?? $fail('Choose someone from the staff.')],

            'floors_count' => ['nullable', 'numeric', 'integer', 'min:1', 'max:200'],
            'floor_area' => ['nullable', 'numeric', 'min:1', 'max:999999'],
            'rooms_count' => ['nullable', 'numeric', 'integer', 'min:1', 'max:1000'],
            'capacity' => ['nullable', 'numeric', 'integer', 'min:1', 'max:100000'],
            'building' => ['nullable', Rule::in(['owned', 'leased'])],
            'lease_ends_on' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01'],

            'deped_school_id' => ['nullable', 'digits:6', Rule::unique('schools')->ignore($school)],
            'permit_number' => ['nullable', 'string', 'max:50'],
            'permit_expires_on' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01'],
            ...DocumentService::rules(),
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'school name', 'code' => 'school code'];
    }

    /** What to save. */
    public function school(): array
    {
        $data = Arr::except($this->validated(), 'head_uuid');
        if (isset($data['phone'])) {
            $data['phone'] = PhoneNumber::clean($data['phone']);
        }
        if ($this->has('head_uuid')) {
            $data['head_id'] = $this->headId($this->validated('head_uuid'));
        }
        // Only a leased building has a lease.
        $building = array_key_exists('building', $data) ? $data['building'] : $this->route('school')?->building;
        if (Arr::hasAny($data, ['building', 'lease_ends_on']) && $building !== 'leased') {
            $data['lease_ends_on'] = null;
        }

        return $data;
    }

    private function headId(mixed $uuid): ?int
    {
        return is_string($uuid) ? User::where('uuid', $uuid)->has('personel')
            // Someone who can't log in anymore stays the head until another one is chosen.
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->route('school')?->head_id))->value('id') : null;
    }
}
