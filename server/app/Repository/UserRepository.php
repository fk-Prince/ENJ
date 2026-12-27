<?php

namespace App\Repository;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Saves a user together with their row in personels or students.
 *
 * @extends BaseRepository<User>
 */
class UserRepository extends BaseRepository
{
    private const PERSONEL_FIELDS = [
        'role', 'birth_date', 'phone', 'current_address', 'permanent_address', 'emergency_name', 'emergency_relationship', 'emergency_phone',
        'position', 'employment_type', 'hired_on', 'education', 'specialization', 'certificates', 'documents',
    ];

    /** Lists of ids: the branches and programs of staff. */
    private const PERSONEL_LISTS = ['school_ids', 'program_ids'];

    /** Staff have a birth date and phone too. These fields go to the row the person has. */
    private const STUDENT_FIELDS = [
        'school_id', 'level', 'year_level', 'birth_date', 'sex', 'address', 'phone', 'personal_email', 'lrn', 'guardian_name', 'guardian_relationship', 'guardian_phone',
    ];

    protected function model(): string
    {
        return User::class;
    }

    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create($this->userFields($data));

            match (UserRole::from($data['role'])) {
                UserRole::Student => $user->student()->create([...Arr::only($data, self::STUDENT_FIELDS), 'student_number' => $this->studentNumber($data['school_id'], $this->takeNumbers("ST-{$data['school_id']}"))]),
                UserRole::Teacher, UserRole::SchoolCashier, UserRole::SchoolRegistrar, UserRole::SchoolAdmin, UserRole::SuperAdmin => $user->personel()->create([...Arr::only($data, self::PERSONEL_FIELDS), 'employee_number' => sprintf('EMP-%03d-%06d', $user->id, $this->takeNumbers('EMP'))]),
                UserRole::Parent => null,
            };
            $user->load(['personel', 'student']);
            $this->saveLists($user, $data);

            return $user;
        });
    }

    /**
     * Many students of one school in a few queries.
     *
     * @param  Collection<int, array<string, mixed>>  $students  All with the same fields, and emails in lowercase.
     * @return Collection<string, int> Their ids by email.
     */
    public function createStudents(int $schoolId, Collection $students): Collection
    {
        if ($students->isEmpty()) {
            return collect();
        }

        return DB::transaction(function () use ($schoolId, $students) {
            $first = $this->takeNumbers("ST-{$schoolId}", $students->count());
            $times = ['created_at' => now(), 'updated_at' => now()];
            $students = $students->values()->map(fn (array $data) => [...$data, 'uuid' => (string) Str::uuid7(), 'school_id' => $schoolId]);
            User::insert($students->map(fn (array $data) => [...$this->userFields($data), ...$times])->all());
            $ids = User::whereIn('uuid', $students->pluck('uuid'))->pluck('id', 'uuid');
            Student::insert($students->map(fn (array $data, int $place) => [
                'user_id' => $ids[$data['uuid']], 'student_number' => $this->studentNumber($schoolId, $first + $place), ...Arr::only($data, self::STUDENT_FIELDS), ...$times,
            ])->all());

            return $students->mapWithKeys(fn (array $data) => [$data['email'] => $ids[$data['uuid']]]);
        });
    }

    /** Students are counted per school: ST-002-000001. */
    private function studentNumber(int $schoolId, int $number): string
    {
        return sprintf('ST-%03d-%06d', $schoolId, $number);
    }

    /**
     * Takes the next numbers of a counter. Counting in one statement keeps them unique when two people save at the same time,
     * and the number of a deleted account never comes back.
     *
     * @return int The first one.
     */
    private function takeNumbers(string $counter, int $count = 1): int
    {
        return DB::scalar('insert into number_counters (name, last) values (?, ?)
            on conflict (name) do update set last = number_counters.last + excluded.last returning last', [$counter, $count]) - $count + 1;
    }

    public function update(Model $record, array $data): User
    {
        return DB::transaction(function () use ($record, $data) {
            $this->closeOldWaysIn($record, $data);
            $record->fill($this->userFields($data));
            if ($record->isDirty('password')) {
                // Old "remember me" cookies stop working.
                $record->setRememberToken(Str::random(60));
                Password::broker()->deleteToken($record);
            }
            $record->save();
            $record->personel?->update(Arr::only($data, self::PERSONEL_FIELDS));
            $record->student?->update(Arr::only($data, self::STUDENT_FIELDS));
            $this->saveLists($record, $data);

            return $record;
        });
    }

    /**
     * Whoever could log in with the old email or role, or before the account was turned off, can't keep that access:
     * links, open log ins and the linked Microsoft account belong to how the account was.
     */
    private function closeOldWaysIn(User $user, array $data): void
    {
        $oldRole = $user->personel?->role;
        $newEmail = isset($data['email']) && $data['email'] !== $user->email;
        $newRole = $oldRole && isset($data['role']) && $data['role'] !== $oldRole->value;
        $turnedOff = $user->is_active && ! ($data['is_active'] ?? true);

        if ($newEmail || $newRole || $turnedOff) {
            Password::broker()->deleteToken($user);
        }
        if ($newRole || $turnedOff) {
            $this->endSessions($user);
        }
        if ($newEmail || $newRole) {
            $user->forceFill(['microsoft_id' => null]);
        }
        if ($newEmail) {
            // Whoever changed it chose an account that exists, so none has to be made.
            $user->student?->forceFill(['microsoft_password' => null]);
        }
        if ($newRole && $oldRole === UserRole::Teacher) {
            // A school admin could have made it, and the office can do more than they can.
            $user->forceFill(['password' => null, 'must_change_password' => false]);
        }
    }

    /** Only what this person added or took away, so two people who save at the same time don't undo each other. */
    private function saveLists(User $user, array $data): void
    {
        foreach (['school_ids' => 'schools', 'program_ids' => 'programs'] as $key => $relation) {
            if ($user->personel && isset($data[$key])) {
                $before = $user->personel->loadMissing($relation)->{$relation}->modelKeys();
                $user->personel->{$relation}()->detach(array_diff($before, $data[$key]));
                $user->personel->{$relation}()->syncWithoutDetaching(array_diff($data[$key], $before));
                $user->personel->unsetRelation($relation);
            }
        }
        $user->personel?->loadMissing('schools');
    }

    public function recordLogin(User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    /** Links to choose a password that were made before this stop working. */
    public function changePassword(User $user, string $password): void
    {
        $user->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();
        Password::broker()->deleteToken($user);
    }

    /** Until they choose a new one with a link, see PasswordLinkService. */
    public function clearPassword(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['password' => null, 'must_change_password' => false])->save();
            $this->endSessions($user);
        });
    }

    public function changePhoto(User $user, string $path): void
    {
        $user->forceFill(['photo_path' => $path])->save();
    }

    /** Ends every log in of this person, also the remembered ones. */
    public function endSessions(User $user): void
    {
        DB::transaction(function () use ($user) {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        });
    }

    public function changeSettings(User $user, array $settings): void
    {
        $user->forceFill(['settings' => array_replace_recursive($user->settings ?? [], $settings)])->save();
    }

    public function linkMicrosoft(User $user, string $microsoftId): void
    {
        $user->forceFill(['microsoft_id' => $microsoftId])->save();
    }

    /** The Microsoft account of this student still has to be made, with this email and first password. Until then nobody gets in with that email. */
    public function awaitMicrosoft(User $user, string $email, string $password): void
    {
        DB::transaction(function () use ($user, $email, $password) {
            $user->forceFill(['email' => $email])->save();
            $user->student->forceFill(['microsoft_password' => $password])->save();
        });
    }

    /** It is made, so the password isn't needed here anymore. */
    public function finishMicrosoft(User $user, string $microsoftId): void
    {
        DB::transaction(function () use ($user, $microsoftId) {
            $this->linkMicrosoft($user, $microsoftId);
            $user->student->forceFill(['microsoft_password' => null])->save();
        });
    }

    public function addGuardian(User $student, int $guardianId, string $relationship): void
    {
        $student->guardians()->syncWithoutDetaching([$guardianId => ['relationship' => $relationship]]);
    }

    public function removeGuardian(User $student, User $guardian): void
    {
        $student->guardians()->detach($guardian->id);
    }

    private function userFields(array $data): array
    {
        return Arr::except($data, [...self::PERSONEL_FIELDS, ...self::PERSONEL_LISTS, ...self::STUDENT_FIELDS]);
    }
}
