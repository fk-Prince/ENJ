<?php

namespace App\Service;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Models\School;
use App\Models\SchoolDraft;
use App\Models\User;
use App\Repository\SchoolDraftRepository;
use App\Repository\SchoolRepository;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SchoolService
{
    public function __construct(private SchoolRepository $schoolRepository, private SchoolDraftRepository $draftRepository, private DocumentService $documentService, private ImageStorage $imageStorage) {}

    /** Super admins see all schools, the rest of the office their own. */
    public function listSchool(User $user): Collection
    {
        return $this->coveredBy($user)->with('head')->withCount(['personels', 'students', 'classes'])->orderBy('name')->get();
    }

    /** From a draft it also gets the logo and documents that were saved with it, and the draft is gone. */
    public function createSchool(array $data, ?SchoolDraft $draft = null): School
    {
        $school = $this->saveWithLogo($draft, $data, $this->prepare($data), function (array $fields, ?SchoolDraft $draft) {
            $fields = ['logo_path' => $draft?->logo_path, 'documents' => $draft?->documents, ...$fields];
            if (collect($fields['documents'])->contains(fn (array $document) => trim($document['title']) === '')) {
                throw ValidationException::withMessages(['documents' => 'Give every document a name.']);
            }
            if ($draft) {
                $this->draftRepository->delete($draft);
            }

            return $this->schoolRepository->create($fields);
        });

        return $this->withCounts($school);
    }

    public function listDraft(): Collection
    {
        return SchoolDraft::latest('updated_at')->latest('id')->get();
    }

    public function saveDraft(?SchoolDraft $draft, array $data): SchoolDraft
    {
        return $this->saveWithLogo($draft, $data, $this->prepare($data), fn (array $fields, ?SchoolDraft $draft) => $draft
            ? $this->draftRepository->update($draft, $fields)
            : $this->draftRepository->create($fields));
    }

    public function deleteDraft(SchoolDraft $draft): void
    {
        // Read again and locked: it may have become a school a moment ago, and then its files are in use.
        $draft = DB::transaction(function () use ($draft) {
            $draft = SchoolDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->draftRepository->delete($draft);

            return $draft;
        });
        $this->documentService->delete($draft->documents);
        $this->imageStorage->delete($draft->logo_path);
    }

    public function updateSchool(School $school, array $data): School
    {
        return $this->withCounts($this->saveWithLogo($school, $data, $this->prepare($data),
            fn (array $fields, School $school) => $this->schoolRepository->update($school, $fields)));
    }

    /**
     * The school that something new belongs to. With just one to choose from, nobody has to choose.
     *
     * @return int The id of the school.
     */
    public function idFor(User $user, ?string $uuid): int
    {
        $isSuperAdmin = $user->hasRole(UserRole::SuperAdmin);
        // Who works at one school gets that one, whatever they send.
        if (! $isSuperAdmin && count($user->schoolIds()) === 1) {
            return $user->schoolIds()[0];
        }
        $ids = $this->coveredBy($user)->when($uuid, fn ($query) => $query->where('uuid', $uuid))->limit(2)->pluck('id');

        return $ids->count() === 1 ? $ids->first() : throw ValidationException::withMessages([
            'school_uuid' => $ids->isEmpty() && ! $uuid && $isSuperAdmin ? 'Add a school first.' : 'Choose a school.',
        ]);
    }

    /**
     * The branches someone who works here gets. Branches they already have and the other person doesn't cover always stay.
     *
     * @param  array<string>  $uuids
     * @return array<int>
     */
    public function idsFor(User $by, array $uuids, ?User $person = null): array
    {
        $choices = $this->coveredBy($by)->pluck('uuid', 'id');
        $uuids = array_unique(array_map(mb_strtolower(...), $uuids));
        $chosen = ! $uuids && $choices->count() === 1 ? $choices : $choices->intersect($uuids);
        if ($uuids && $chosen->count() !== count($uuids)) {
            throw ValidationException::withMessages(['school_uuids' => $by->hasRole(UserRole::SuperAdmin) ? 'Choose schools from the list.' : 'Choose from your own schools.']);
        }
        $kept = array_diff($person?->schoolIds() ?? [], $choices->keys()->all());

        return [...$chosen->keys()->all(), ...$kept] ?: throw ValidationException::withMessages(['school_uuids' => 'Choose at least one school.']);
    }

    /** @return Builder<School> The ones this person looks after, see SchoolGuard. */
    private function coveredBy(User $user): Builder
    {
        return School::query()->unless($user->hasRole(UserRole::SuperAdmin), fn ($query) => $query->whereKey($user->schoolIds()));
    }

    /**
     * Saves a school or draft with its documents. Of the old and the new logo, only the one in use is kept.
     *
     * @template TModel of School|SchoolDraft
     *
     * @param  Closure(array, School|SchoolDraft|null): TModel  $save  Gets the fields, and the owner as it is now.
     * @return TModel
     */
    private function saveWithLogo(School|SchoolDraft|null $owner, array $data, array $fields, Closure $save): School|SchoolDraft
    {
        $old = null;
        try {
            $saved = $this->documentService->save($owner, $data, function (array $documents, ?Model $owner) use ($fields, $save, &$old) {
                $old = $owner?->logo_path;

                return $save([...$fields, ...$documents], $owner);
            });
        } catch (Throwable $problem) {
            $this->imageStorage->delete($fields['logo_path'] ?? null);

            throw $problem;
        }
        if ($old !== $saved->logo_path) {
            $this->imageStorage->delete($old);
        }

        return $saved;
    }

    /** Saves the logo. A school that uses the ENJ logo has none of its own. */
    private function prepare(array $data): array
    {
        if ($data['uses_enj_logo'] ?? false) {
            $data['logo_path'] = null;
        } elseif ($logo = $data['logo'] ?? null) {
            $data['logo_path'] = $this->imageStorage->save('schools', $logo->get(), $logo->extension());
        }

        return Arr::except($data, [...DocumentService::FIELDS, 'logo']);
    }

    private function withCounts(School $school): School
    {
        return $school->load('head')->loadCount(['personels', 'students', 'classes']);
    }
}
