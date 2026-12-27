<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\Award;
use App\Models\Course;
use App\Models\User;
use App\Repository\AwardRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AwardService
{
    public function __construct(private AwardRepository $awardRepository, private NotificationService $notificationService) {}

    /** Admins see the latest awards of their school, students their own. */
    public function listAward(User $user): Collection
    {
        return Award::with(['student', 'course'])
            ->whereIn('student_id', $user->isAdmin() ? User::managedBy($user)->select('users.id') : [$user->id])
            ->latest('id')->limit(100)->get();
    }

    public function createAward(array $data, User $by): Award
    {
        $studentId = User::managedBy($by)->where('uuid', $data['student_uuid'])->withRole(UserRole::Student)->value('id')
            ?? throw ValidationException::withMessages(['student_uuid' => 'Choose a student.']);
        $award = $this->awardRepository->create([...$this->prepare($data), 'student_id' => $studentId]);
        $this->notificationService->send([$studentId], "You received an award: {$award->title}");

        return $award->load(['student', 'course']);
    }

    public function updateAward(Award $award, array $data): Award
    {
        return $this->awardRepository->update($award, $this->prepare($data))->load(['student', 'course']);
    }

    public function deleteAward(Award $award): void
    {
        $this->awardRepository->delete($award);
    }

    private function prepare(array $data): array
    {
        if (array_key_exists('course_uuid', $data)) {
            $data['course_id'] = $data['course_uuid'] ? Course::where('uuid', $data['course_uuid'])->value('id') : null;
        }

        return Arr::except($data, ['student_uuid', 'course_uuid']);
    }
}
