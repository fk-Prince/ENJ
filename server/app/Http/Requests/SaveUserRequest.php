<?php

namespace App\Http\Requests;

use App\Enums\Education;
use App\Enums\EmploymentType;
use App\Enums\StudentLevel;
use App\Enums\UserRole;
use App\Guard\UserGuard;
use App\Models\Program;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Service\DocumentService;
use App\Service\PlaceService;
use App\Service\SchoolService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/** For creating and changing accounts. Only the office reaches it, see routes/api.php. UserGuard says which accounts. */
class SaveUserRequest extends FormRequest
{
    /** What each step of the form for staff asks, see CheckUserRequest. */
    public const STEPS = [
        'account' => ['role', 'school_uuid', 'school_uuids', 'school_uuids.*', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'login_id', 'birth_date', 'photo', 'is_active', 'password'],
        'contact' => [
            'phone', 'emergency_name', 'emergency_relationship', 'emergency_phone', 'same_address',
            'current_address', 'current_address.province', 'current_address.city', 'current_address.barangay', 'current_address.street', 'current_address.zip_code',
            'permanent_address', 'permanent_address.province', 'permanent_address.city', 'permanent_address.barangay', 'permanent_address.street', 'permanent_address.zip_code',
        ],
        'work' => ['hired_on', 'employment_type', 'program_uuids', 'program_uuids.*', 'position'],
        'qualifications' => [
            'education', 'specialization', 'certificates', 'certificates.*.type', 'certificates.*.title', 'certificates.*.number', 'certificates.*.expires_on',
            'documents', 'documents.*.id', 'documents.*.title', 'documents.*.expires_on',
        ],
    ];

    private const REFUSED = ['prohibited'];

    /** The branches to save, or null when they stay as they are. */
    private ?array $schoolIds = null;

    private ?Collection $programs = null;

    public function authorize(): bool
    {
        if ($this->person()) {
            UserGuard::requireManage($this->user(), $this->person());
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['email', 'login_id'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtolower(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $person = $this->person();
        $required = $person ? 'sometimes' : 'required';
        $role = $this->role();
        // Without a role nothing is refused, so the only error is the missing role.
        $isStudent = $role === UserRole::Student;
        $isStaff = $this->isStaff();
        $isTeacher = ! $role || $role === UserRole::Teacher;
        $isOffice = ! $role || in_array($role, UserRole::DESK, true);
        // New staff always get a User ID. Teachers from before may still have none, and use only Microsoft.
        $needsLogin = ! $person || (! $person->login_id && (in_array($role, UserRole::DESK, true) || $this->filled('password')));
        $level = $this->input('level', $person?->student?->level->value);
        $for = fn (bool $isTheirs, array $rules) => $isTheirs ? $rules : self::REFUSED;
        $year = [$person && ! $this->has('level') ? 'sometimes' : 'required', 'integer'];

        return [
            'role' => [$required, Rule::in(array_column($this->allowedRoles(), 'value'))],
            'first_name' => [$required, 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'email' => [$required, 'email', 'max:255', Rule::unique('users')->ignore($person)],
            'is_active' => ['sometimes', 'boolean'],
            // The website makes it small and square first.
            'photo' => ['nullable', 'image', 'mimes:jpg,png,webp', 'max:2048'],

            'level' => $for($isStudent, [$required, Rule::enum(StudentLevel::class)]),
            'year_level' => match ($isStudent ? $level : null) {
                'senior_high' => [...$year, 'between:11,12'],
                'college' => [...$year, 'between:1,5'],
                default => self::REFUSED,
            },
            'school_uuid' => $for(! $isStaff || ! $role, ['nullable', 'uuid']),

            'login_id' => $for($isStaff, [...($needsLogin ? ['required'] : ['sometimes', 'required']), 'string', 'max:50', 'alpha_dash:ascii', ...(in_array($role, $this->allowedRoles(), true) ? [Rule::unique('users')->ignore($person)] : [])]),
            'password' => $for($isStaff && $person?->is($this->user()), ['sometimes', 'required', 'string', Password::defaults()]),
            'birth_date' => $for($isStaff, ['bail', 'nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:today']),

            'phone' => $for($isStaff, [...($person ? ['sometimes'] : []), 'required', 'string', 'max:30', new PhoneNumber]),
            // The permanent address is the current one. Whatever is sent for it doesn't count then.
            'same_address' => $for($isStaff, ['sometimes', 'boolean']),
            'current_address' => $for($isStaff, ['nullable', 'array']),
            'permanent_address' => $for($isStaff, $this->boolean('same_address') ? ['exclude'] : ['nullable', 'array']),
            ...($isStaff ? $this->addressRules('current_address') : []),
            ...($isStaff && ! $this->boolean('same_address') ? $this->addressRules('permanent_address') : []),
            // The two belong together, so changing one means sending both.
            'emergency_name' => $for($isStaff, ['nullable', 'present_with:emergency_phone', 'required_with:emergency_phone', 'string', 'max:150']),
            'emergency_phone' => $for($isStaff, ['nullable', 'present_with:emergency_name', 'required_with:emergency_name', 'string', 'max:30', new PhoneNumber]),
            'emergency_relationship' => $for($isStaff, ['nullable', 'string', 'max:50']),

            // Which ones someone may choose, and if they have to, is up to SchoolService.
            'school_uuids' => $for($isStaff && $role !== UserRole::SuperAdmin, ['nullable', 'array']),
            'hired_on' => $for($isStaff, ['bail', 'nullable', 'date_format:Y-m-d', 'after:1950-01-01', 'before_or_equal:'.today()->addYear()->toDateString()]),
            'employment_type' => $for($isTeacher, ['nullable', Rule::enum(EmploymentType::class)]),
            'program_uuids' => $for($isTeacher, ['nullable', 'array', 'max:100']),
            'position' => $for($isOffice, ['nullable', 'string', 'max:100']),

            'education' => $for($isTeacher, ['nullable', Rule::enum(Education::class)]),
            'specialization' => $for($isTeacher, ['nullable', 'string', 'max:150']),
            'certificates' => $for($isTeacher, ['nullable', 'array', 'max:20']),

            ...($isStaff ? ['school_uuids.*' => ['bail', 'uuid', 'distinct'], ...DocumentService::rules()] : array_fill_keys(DocumentService::FIELDS, self::REFUSED)),
            ...($isTeacher ? [
                'program_uuids.*' => ['bail', 'uuid', 'distinct', Rule::in($this->filled('program_uuids') ? $this->programs()->keys() : [])],
                'certificates.*.type' => ['required', Rule::in(['NTTC', 'NC'])],
                'certificates.*.title' => ['required', 'string', 'max:100'],
                'certificates.*.number' => ['required', 'string', 'max:50'],
                'certificates.*.expires_on' => ['bail', 'nullable', 'date_format:Y-m-d', 'after:1900-01-01'],
            ] : []),
        ];
    }

    public function messages(): array
    {
        return $this->isStaff() ? ['password.prohibited' => 'They choose their own password with their link.'] : [];
    }

    public function attributes(): array
    {
        return ['position' => 'job title'];
    }

    public function after(): array
    {
        return [$this->checkLogin(...), $this->chooseSchools(...)];
    }

    /** What to save. */
    public function account(): array
    {
        $person = $this->person();
        $role = $this->role();
        // Fields of another role can still be sent empty. An empty password would remove the one they have.
        $refused = array_keys($this->rules(), self::REFUSED, true);
        $data = Arr::except($this->validated(), [...$refused, 'school_uuid', 'school_uuids', 'program_uuids']);

        if ($role === UserRole::Student && (! $person?->schoolIds() || $this->filled('school_uuid'))) {
            $data['school_id'] = app(SchoolService::class)->idFor($this->user(), $this->validated('school_uuid'));
        }
        if (! $this->isStaff()) {
            return $data;
        }

        foreach (Arr::whereNotNull(Arr::only($data, ['phone', 'emergency_phone'])) as $field => $number) {
            $data[$field] = PhoneNumber::clean($number);
        }
        foreach (Arr::whereNotNull(Arr::only($data, ['current_address', 'permanent_address'])) as $field => $address) {
            $data[$field] = PlaceService::address($address);
        }
        if ($this->boolean('same_address')) {
            $data['permanent_address'] = array_key_exists('current_address', $data) ? $data['current_address'] : $person?->personel->current_address;
        }
        unset($data['same_address']);
        if (isset($data['certificates'])) {
            $data['certificates'] = array_map(fn (array $certificate) => [
                ...Arr::only($certificate, ['type', 'title', 'number']), 'expires_on' => $certificate['expires_on'] ?? null,
            ], array_values($data['certificates']));
        }
        if ($role === UserRole::Teacher && $this->has('program_uuids')) {
            $data['program_ids'] = $this->programs()->only($this->validated('program_uuids') ?? [])->values()->all();
        }
        if ($this->schoolIds !== null) {
            $data['school_ids'] = $this->schoolIds;
        }

        // What doesn't fit the new role goes away.
        return match (true) {
            ! $person || $person->role === $role => $data,
            $role === UserRole::Teacher => [...$data, 'position' => null],
            $person->role === UserRole::Teacher => [...$data, ...array_fill_keys(['employment_type', 'education', 'specialization', 'certificates'], null), 'program_ids' => []],
            default => $data,
        };
    }

    /** An address can be left out, but not half filled in. */
    private function addressRules(string $field): array
    {
        return Arr::prependKeysWith(app(PlaceService::class)->rules(["required_with:{$field}", 'nullable'], $this->input("{$field}.province"), $this->input("{$field}.city")), "{$field}.");
    }

    /** The website always sends these fields, so only a change is refused. */
    protected function checkLogin(Validator $validator): void
    {
        $person = $this->person();
        if (! $person || UserGuard::canChangeLogin($this->user(), $person)) {
            return;
        }
        foreach (['email', 'login_id', 'is_active'] as $field) {
            if ($this->has($field) && ! $validator->errors()->has($field) && $this->input($field) != $person->{$field}) {
                $validator->errors()->add($field, 'This person also works at another school, so only an administrator can change this.');
            }
        }
    }

    /** Super admins look after every branch, so they have none of their own. */
    protected function chooseSchools(Validator $validator): void
    {
        $person = $this->person();
        $role = $this->role();
        $changesKind = $person && $person->role !== $role && in_array(UserRole::SuperAdmin, [$person->role, $role], true);
        if (! $role || ! $this->isStaff() || ($person && ! $changesKind && ! $this->has('school_uuids')) || $validator->errors()->hasAny(['role', 'school_uuids', 'school_uuids.*'])) {
            return;
        }

        try {
            $this->schoolIds = $role === UserRole::SuperAdmin ? [] : app(SchoolService::class)->idsFor($this->user(), array_values($this->input('school_uuids') ?? []), $person);
        } catch (ValidationException $problem) {
            $validator->errors()->merge($problem->errors());
        }
    }

    /** @return array<int>|null */
    protected function schoolIds(): ?array
    {
        return $this->schoolIds;
    }

    /** Whose account it is. Null when it is new. */
    protected function person(): ?User
    {
        return $this->route('user');
    }

    private function role(): ?UserRole
    {
        $role = $this->input('role');

        return (is_string($role) ? UserRole::tryFrom($role) : null) ?? $this->person()?->role;
    }

    /** Also when there is no role yet, see rules(). */
    private function isStaff(): bool
    {
        return ! in_array($this->role(), [UserRole::Student, UserRole::Parent], true);
    }

    /**
     * The programs a teacher can get. Inactive ones can stay, but not be added.
     *
     * @return Collection<string, int> Their ids by uuid.
     */
    private function programs(): Collection
    {
        return $this->programs ??= Program::where('is_active', true)->orWhereIn('id', $this->person()?->personel?->programs()->pluck('programs.id') ?? [])->pluck('id', 'uuid');
    }

    /**
     * Teachers and the office can switch. A student can't become a teacher, that is a new account.
     *
     * @return array<UserRole>
     */
    private function allowedRoles(): array
    {
        $person = $this->person();

        return array_filter(UserGuard::rolesGivenBy($this->user()), fn (UserRole $role) => match (true) {
            $person === null => true,
            $person->personel !== null => in_array($role, [UserRole::Teacher, ...UserRole::DESK], true),
            default => $role === $person->role,
        });
    }
}
