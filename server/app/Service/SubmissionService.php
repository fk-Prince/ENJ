<?php

namespace App\Service;

use App\Guard\ActivityGuard;
use App\Models\Activity;
use App\Models\CourseClass;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\User;
use App\Repository\FileRepository;
use App\Repository\SubmissionDraftRepository;
use App\Repository\SubmissionRepository;
use App\Repository\SubmissionVersionRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SubmissionService
{
    public function __construct(
        private SubmissionRepository $submissionRepository,
        private SubmissionVersionRepository $submissionVersionRepository,
        private SubmissionDraftRepository $submissionDraftRepository,
        private FileRepository $fileRepository,
        private FileService $fileService,
        private NotificationService $notificationService,
    ) {}

    /** Of the classes this person teaches, or of one of them. Admins see all of their school, also of students who left. */
    public function list(Activity $activity, User $user, ?string $classUuid): Collection
    {
        $classes = CourseClass::visibleTo($user)->where('course_id', $activity->course_id)->when($classUuid, fn ($class) => $class->where('uuid', $classUuid));

        return $activity->submissions()->with(['file', 'versions.file', 'student', 'quizAnswers'])
            ->when($user->isAdmin() && ! $classUuid, fn ($work) => $work->whereIn('student_id', User::managedBy($user)->select('users.id')),
                fn ($work) => $work->whereExists(fn ($enrolled) => $enrolled->from('enrollments')
                    ->whereColumn('enrollments.student_id', 'submissions.student_id')->whereColumn('enrollments.term_id', 'submissions.term_id')
                    ->whereIn('enrollments.class_id', $classes->select('classes.id'))))
            ->orderBy('submitted_at')->get();
    }

    /** Their earlier work stays with its score, but from now on only this one counts. */
    public function submit(Activity $activity, CourseClass $class, User $student, UploadedFile $upload): Submission
    {
        return DB::transaction(function () use ($activity, $class, $student, $upload) {
            $earlier = $this->requireAllowed($activity, $class, $student);
            $this->requireNoDraft($activity, $class, $student);

            return $this->add($activity, $class, $student, $earlier, $this->fileService->store($upload, $student)->id);
        });
    }

    /** Keeps the file until the student submits it. Only they see it. */
    public function saveDraft(Activity $activity, CourseClass $class, User $student, UploadedFile $upload): SubmissionDraft
    {
        return DB::transaction(function () use ($activity, $class, $student, $upload) {
            $this->requireAllowed($activity, $class, $student);
            $this->requireNoDraft($activity, $class, $student);

            return $this->submissionDraftRepository->create([
                'activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $class->term_id,
                'file_id' => $this->fileService->store($upload, $student)->id, 'saved_at' => now(),
            ])->load('file');
        });
    }

    public function submitDraft(Activity $activity, CourseClass $class, User $student): Submission
    {
        return DB::transaction(function () use ($activity, $class, $student) {
            $this->lock($student->id);
            $draft = $this->requireDraft($activity, $class, $student);
            $earlier = $this->requireAllowed($activity, $class, $student);
            $this->submissionDraftRepository->delete($draft);

            return $this->add($activity, $class, $student, $earlier, $draft->file_id);
        });
    }

    /** Also after the due date. */
    public function removeDraft(Activity $activity, CourseClass $class, User $student): void
    {
        DB::transaction(function () use ($activity, $class, $student) {
            $this->lock($student->id);
            $draft = $this->requireDraft($activity, $class, $student);
            $this->submissionDraftRepository->delete($draft);
            $this->fileRepository->release($draft->file);
        });
    }

    /** The newest work the student submitted this term. In a transaction, their next request waits for this one, so two quick clicks can't submit twice. */
    public function earlierWork(Activity $activity, CourseClass $class, User $student): ?Submission
    {
        $this->lock($student->id);

        return $activity->submissions()->where('student_id', $student->id)->where('term_id', $class->term_id)->with('file')->first();
    }

    /** @param  int|null  $number  Which work the teacher looked at. The student may have submitted another one since then. */
    public function grade(Submission $submission, User $teacher, float $score, ?string $feedback, ?int $number = null): Submission
    {
        DB::transaction(function () use ($submission, $score, $feedback, $number) {
            $this->lock($submission->student_id);
            $submission->refresh()->load(['activity', 'file', 'student', 'quizAnswers', 'versions.file']);
            abort_if($number !== null && $number !== $submission->number(), 409, 'The student submitted another work in the meantime. Refresh the page to see it.');
            $this->submissionRepository->update($submission, ['score' => $score, 'feedback' => $feedback, 'graded_at' => now()]);
        });
        $this->notificationService->send([$submission->student_id], "Graded: {$submission->activity->title}");

        return $submission;
    }

    /** Call it in a transaction. Everything that changes the work of a student waits here for its turn. */
    private function lock(int $studentId): void
    {
        User::whereKey($studentId)->lockForUpdate()->first();
    }

    /** Whether the student can submit one (more) work. Returns their newest one. */
    private function requireAllowed(Activity $activity, CourseClass $class, User $student): ?Submission
    {
        abort_if($activity->type->isQuiz(), 422, 'Answer the questions of this quiz instead of submitting a file.');
        abort_if($activity->max_score === null, 422, 'There is nothing to submit here.');
        $earlier = $this->earlierWork($activity, $class, $student);
        $allowed = $activity->submissionsAllowed();
        abort_if($earlier && $earlier->number() >= $allowed, 409, $allowed === 1
            ? 'You already submitted your work, and you can only submit once here. Ask your teacher if something is wrong with it.'
            : "You can't submit another work, because only {$allowed} are allowed here. Ask your teacher if something is wrong with your last one.");
        ActivityGuard::requireNotClosed($activity, $class);

        return $earlier;
    }

    private function draftOf(Activity $activity, CourseClass $class, User $student): ?SubmissionDraft
    {
        return $activity->drafts()->where('student_id', $student->id)->where('term_id', $class->term_id)->with('file')->first();
    }

    private function requireNoDraft(Activity $activity, CourseClass $class, User $student): void
    {
        if ($draft = $this->draftOf($activity, $class, $student)) {
            abort(409, "You saved \"{$draft->file->name}\" to submit later. Submit it or remove it first.");
        }
    }

    private function requireDraft(Activity $activity, CourseClass $class, User $student): SubmissionDraft
    {
        return $this->draftOf($activity, $class, $student) ?? abort(409, 'You have no saved file here anymore. Refresh the page to see what you submitted.');
    }

    /** The new work takes the place of the earlier one, which becomes a version of it. */
    private function add(Activity $activity, CourseClass $class, User $student, ?Submission $earlier, int $fileId): Submission
    {
        $new = ['file_id' => $fileId, 'submitted_at' => now()];

        if (! $earlier) {
            $submission = $this->submissionRepository->create([...$new, 'activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $class->term_id]);
        } else {
            $this->submissionVersionRepository->create([
                'submission_id' => $earlier->id, 'number' => $earlier->number(),
                ...$earlier->only(['file_id', 'submitted_at', 'score', 'feedback', 'graded_at']),
            ]);
            $submission = $this->submissionRepository->update($earlier, [...$new, 'score' => null, 'feedback' => null, 'graded_at' => null]);
        }

        return $submission->load(['file', 'versions.file']);
    }
}
