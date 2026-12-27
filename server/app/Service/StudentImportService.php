<?php

namespace App\Service;

use App\Enums\StudentLevel;
use App\Models\Group;
use App\Models\School;
use App\Models\User;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use App\Support\StudentList;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Makes accounts for a list of students, see StudentList for the file. All of them, or none when something is wrong. */
class StudentImportService
{
    public function __construct(
        private UserRepository $userRepository,
        private GroupRepository $groupRepository,
        private SchoolService $schoolService,
        private NotificationService $notificationService,
        private SecurityLogService $securityLogService,
    ) {}

    /** @param  bool  $onlyCheck  Says what would happen, and saves nothing. */
    public function import(User $by, UploadedFile $file, ?string $schoolUuid, bool $onlyCheck): array
    {
        $schoolId = $this->schoolService->idFor($by, $schoolUuid);
        $rows = collect(StudentList::read($file))->map(fn (array $row) => [...$row, 'email' => mb_strtolower($row['email'])]);

        $result = DB::transaction(function () use ($rows, $schoolId, $onlyCheck) {
            // One list at a time, so a second click finds the students of the first one.
            School::whereKey($schoolId)->lockForUpdate()->first();
            $known = User::whereIn('email', $rows->pluck('email'))->whereHas('student', fn ($student) => $student->where('school_id', $schoolId))->pluck('id', 'email');
            $groups = Group::where('school_id', $schoolId)->get()->keyBy(fn (Group $group) => mb_strtolower($group->name));
            $new = $rows->reject(fn (array $row) => $known->has($row['email']));
            $errors = $this->errorsIn($rows, $known);
            $isSaved = ! $onlyCheck && ! $errors;

            if ($isSaved) {
                $ids = $known->union($this->userRepository->createStudents($schoolId, $new->map($this->account(...))->values()));
                $this->addToGroups($rows, $groups, $ids, $schoolId);
            }

            return [
                'saved' => $isSaved,
                'rows' => $rows->count(),
                'added' => $new->count(),
                'existing' => $rows->count() - $new->count(),
                'new_groups' => $this->byGroup($rows)->diffKeys($groups)->map(fn (Collection $members) => $members->first()['group'])->values(),
                'errors' => $errors,
            ];
        });
        if ($result['saved']) {
            $this->securityLogService->record('Students imported', details: ['accounts' => $result['added'], 'school' => $schoolId]);
        }

        return $result;
    }

    /**
     * @param  Collection<int, array<string, string>>  $rows
     * @param  Collection<string, int>  $known  Students of this school, their ids by email.
     * @return array<array{line: int, message: string}>
     */
    private function errorsIn(Collection $rows, Collection $known): array
    {
        $taken = User::whereIn('email', $rows->pluck('email')->diff($known->keys()))->toBase()->pluck('id', 'email');
        $seen = [];
        $errors = [];

        foreach ($rows as $line => $row) {
            $messages = $this->wrongCells($row);
            $firstLine = $row['email'] === '' ? $line : $seen[$row['email']] ??= $line;
            if ($firstLine !== $line) {
                $messages[] = "This email address is on line {$firstLine} too.";
            }
            if ($taken->has($row['email'])) {
                $messages[] = 'This email address is already used by someone else.';
            }
            array_push($errors, ...array_map(fn (string $message) => ['line' => $line, 'message' => $message], $messages));
        }

        return $errors;
    }

    /** @return array<string> The same rules as for one account, see SaveUserRequest. */
    private function wrongCells(array $row): array
    {
        $level = $this->level($row['program']);
        [$years, $yearMessage] = match ($level) {
            StudentLevel::SeniorHigh => [['bail', 'required', 'integer', 'between:11,12'], 'Enter the year: 11 or 12 for Senior High.'],
            StudentLevel::College => [['bail', 'required', 'integer', 'between:1,5'], 'Enter the year: 1 to 5 for College.'],
            default => [[], ''],
        };

        return Validator::make([...$row, 'program' => $level?->value], [
            'first_name' => ['required', 'max:100'],
            'middle_name' => ['max:100'],
            'last_name' => ['required', 'max:100'],
            'suffix' => ['max:10'],
            'email' => ['bail', 'required', 'email', 'max:255'],
            'program' => ['required'],
            'year' => $years,
            'group' => ['max:100'],
        ], [
            'max' => 'The :attribute is too long. Use at most :max characters.',
            'email.email' => 'The email address is not right. It should look like juan@example.com.',
            'program' => 'Enter the program: Senior High, College or Tech-voc.',
            'year' => $yearMessage,
        ])->errors()->all();
    }

    /** Also when it is written like "senior high" or "TECH VOC". */
    private function level(string $program): ?StudentLevel
    {
        $plain = fn (string $text) => preg_replace('/[^a-z]/', '', mb_strtolower($text));

        return Arr::first(StudentLevel::cases(), fn (StudentLevel $level) => $plain($level->value) === $plain($program));
    }

    /** They log in with Microsoft, so there is no User ID or password. */
    private function account(array $row): array
    {
        $level = $this->level($row['program']);

        return [
            ...Arr::only($row, ['first_name', 'last_name', 'email']),
            'middle_name' => $row['middle_name'] ?: null,
            'suffix' => $row['suffix'] ?: null,
            'level' => $level->value,
            'year_level' => $level === StudentLevel::TechVoc ? null : (int) $row['year'],
        ];
    }

    /** By the name in lowercase, so "Grade 11 a" is the group "Grade 11 A". */
    private function byGroup(Collection $rows): Collection
    {
        return $rows->where('group', '!==', '')->groupBy(fn (array $row) => mb_strtolower($row['group']));
    }

    /** @param  Collection<string, int>  $ids  Of the students, by email. */
    private function addToGroups(Collection $rows, Collection $groups, Collection $ids, int $schoolId): void
    {
        foreach ($this->byGroup($rows) as $name => $members) {
            $group = $groups->get($name) ?? $this->groupRepository->create(['school_id' => $schoolId, 'name' => $members->first()['group']]);
            $added = $this->groupRepository->addMembers($group, $members->map(fn (array $row) => $ids[$row['email']])->values());
            $this->notificationService->send($added, "You are now in the group {$group->name}");
        }
    }
}
