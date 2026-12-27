<?php

namespace App\Service;

use App\Guard\CommentGuard;
use App\Models\Activity;
use App\Models\ActivityComment;
use App\Models\User;
use App\Repository\CommentRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Comments between a student and their teacher on a section with a score. */
class CommentService
{
    public function __construct(
        private CommentRepository $commentRepository,
        private FileService $fileService,
        private NotificationService $notificationService,
    ) {}

    /**
     * An empty comment that says which conversation is meant. Its term is the one of the chosen class,
     * or of the newest class the student is in.
     */
    public function conversation(Activity $activity, User $student, ?string $classUuid): ActivityComment
    {
        abort_if($activity->max_score === null, 422, 'Only sections with a highest score have comments.');
        $class = $activity->course->classes()->whereHas('students', fn ($students) => $students->whereKey($student->id))
            ->when($classUuid, fn ($classes) => $classes->where('uuid', $classUuid))->first();
        abort_unless($class && $class->activities()->whereKey($activity->id)->wherePivotNotNull('given_at')->exists(), 403, 'The class does not have this.');

        return new ActivityComment(['activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $class->term_id]);
    }

    /** Oldest first. */
    public function list(ActivityComment $conversation, User $user): Collection
    {
        $canWrite = CommentGuard::canWrite($user, $conversation);

        return ActivityComment::inConversationOf($conversation)->with(['author', 'files'])->orderBy('id')->get()
            ->each(fn (ActivityComment $comment) => $comment->setAttribute('can_change', $canWrite && $comment->author_id === $user->id));
    }

    /** @param  array<UploadedFile>  $uploads */
    public function add(ActivityComment $conversation, User $author, ?string $body, array $uploads): ActivityComment
    {
        $comment = DB::transaction(function () use ($conversation, $author, $body, $uploads) {
            $comment = $this->commentRepository->create([...$conversation->conversation(), 'author_id' => $author->id, 'body' => $body]);
            $this->commentRepository->attachFiles($comment, collect($uploads)->map(fn (UploadedFile $upload) => $this->fileService->store($upload, $author)));

            return $comment;
        });
        $this->tellOtherSide($comment);

        return $comment->load(['author', 'files']);
    }

    public function change(ActivityComment $comment, ?string $body): ActivityComment
    {
        return $this->commentRepository->update($comment, ['body' => $body])->load(['author', 'files']);
    }

    /** Its files are deleted a day later by files:prune. */
    public function remove(ActivityComment $comment): void
    {
        $this->commentRepository->delete($comment);
    }

    /** The teacher of the class, who can be missing, or the student. */
    private function tellOtherSide(ActivityComment $comment): void
    {
        $activity = $comment->activity;
        $recipient = $comment->author_id !== $comment->student_id
            ? $comment->student_id
            : $comment->student->classes()->where('classes.course_id', $activity->course_id)->where('classes.term_id', $comment->term_id)->first()?->teacher_id;

        $this->notificationService->send(array_filter([$recipient]), "New comment on {$activity->title}");
    }
}
