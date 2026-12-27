<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use App\Repository\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function __construct(private UserRepository $userRepository, private SecurityLogService $securityLogService, private PhotoService $photoService, private DocumentService $documentService) {}

    /** Only the accounts this person looks after. With onlyStaff, those who work at a school and can log in. */
    public function listUser(User $office, ?string $role, ?string $search, ?string $schoolUuid, bool $onlyStaff = false): LengthAwarePaginator
    {
        $inSchool = fn ($school) => $school->where('uuid', $schoolUuid);

        return User::managedBy($office)->search($search)->with(['personel.programs', 'student.school'])
            ->when($schoolUuid, fn ($query) => $query->where(fn ($either) => $either->whereHas('student.school', $inSchool)->orWhereHas('personel.schools', $inSchool)))
            ->when($onlyStaff, fn ($query) => $query->has('personel')->where('is_active', true))
            ->when($role, fn ($query) => $query->withRole(UserRole::from($role)))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(50);
    }

    /** Staff start without a password. They choose one with a link, see PasswordLinkService. */
    public function createUser(array $data): User
    {
        $user = $this->documentService->save(null, $data, fn (array $documents) => $this->userRepository->create([...$this->fields($data), ...$documents]));
        $this->savePhoto($user, $data);
        $this->securityLogService->record('Account created', $user, ['role' => $user->role->value]);

        return $user;
    }

    public function updateUser(User $user, array $data, User $changedBy): User
    {
        $losesAccess = ($data['role'] ?? $user->role->value) !== $user->role->value || ! ($data['is_active'] ?? true);

        // This way there is always at least one super admin.
        if ($losesAccess && $user->is($changedBy)) {
            throw ValidationException::withMessages(['role' => "You can't take away your own admin access."]);
        }
        if (isset($data['school_ids'])) {
            $this->requireNoClassesOutside($user, $data['school_ids']);
        }
        if (isset($data['school_id']) && [$data['school_id']] !== $user->schoolIds() && $user->classes()->open()->exists()) {
            throw ValidationException::withMessages(['school_uuid' => 'This person still has classes this term. Take them out of those classes first.']);
        }
        if (($data['level'] ?? null) === 'tech_voc') {
            $data['year_level'] = null;
        }

        $this->documentService->save($user->personel, $data, fn (array $documents) => $this->userRepository->update($user, [...$this->fields($data), ...$documents]));
        $this->savePhoto($user, $data);
        // Only the names of the fields, never their contents.
        $this->securityLogService->record('Account changed', $user, ['fields' => array_keys($data), 'role' => $user->role->value]);

        return $user;
    }

    /** The files of their enrollments and their own papers go too. The database deletes the rest. */
    public function deleteUser(User $user): void
    {
        $documents = DB::transaction(function () use ($user) {
            $documents = $user->termEnrollments()->lockForUpdate()->pluck('documents')->flatten(1)->concat($user->personel?->documents ?? [])->filter();
            $this->userRepository->delete($user);

            return $documents;
        });
        $this->documentService->delete($documents);
        $this->securityLogService->record('Account deleted', $user);
    }

    /**
     * A class has a teacher of its own branch, so someone can't leave a branch where they still teach.
     *
     * @param  array<int>  $schoolIds  The branches they are going to have.
     */
    public function requireNoClassesOutside(User $user, array $schoolIds): void
    {
        $left = array_diff($user->schoolIds(), $schoolIds);
        $names = $left ? School::whereKey($left)->whereIn('id', $user->taughtClasses()->open()->select('school_id'))->orderBy('name')->pluck('name') : collect();
        if ($names->isNotEmpty()) {
            throw ValidationException::withMessages(['school_uuids' => "This person still has classes this term at {$names->join(', ', ' and ')}. Take them out of those classes first."]);
        }
    }

    /** Without what is saved separately. */
    private function fields(array $data): array
    {
        return Arr::except($data, ['photo', ...DocumentService::FIELDS]);
    }

    private function savePhoto(User $user, array $data): void
    {
        if (isset($data['photo'])) {
            $this->photoService->change($user, $data['photo']->get(), $data['photo']->extension());
        }
    }

    public function addGuardian(User $student, string $guardianUuid, string $relationship, User $by): void
    {
        abort_unless($student->hasRole(UserRole::Student), 422, 'Parents can only be added to students.');

        $guardianId = User::managedBy($by)->where('uuid', $guardianUuid)->withRole(UserRole::Parent)->value('id')
            ?? throw ValidationException::withMessages(['guardian_uuid' => 'Choose a parent account.']);

        $this->userRepository->addGuardian($student, $guardianId, $relationship);
    }

    public function removeGuardian(User $student, User $guardian): void
    {
        $this->userRepository->removeGuardian($student, $guardian);
    }
}
