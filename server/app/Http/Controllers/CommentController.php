<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Guard\ActivityGuard;
use App\Guard\CommentGuard;
use App\Http\Resources\CommentResource;
use App\Models\Activity;
use App\Models\ActivityComment;
use App\Models\File;
use App\Models\User;
use App\Service\CommentService;
use App\Service\FileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as FileResponse;

class CommentController extends Controller
{
    private const EMPTY = 'Write something, or add a file.';

    public function __construct(private CommentService $commentService, private FileService $fileService) {}

    public function index(Request $request, Activity $activity)
    {
        return CommentResource::collection($this->commentService->list($this->conversation($request, $activity, 'student'), $request->user()));
    }

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $conversation = $this->conversation($request, $activity, 'student_uuid');
        CommentGuard::requireWrite($request->user(), $conversation);
        $input = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:5000'],
            'files' => ['sometimes', 'array', 'max:5'],
            'files.*' => FileService::attachmentRules(),
        ], ['body.required_without' => self::EMPTY]);
        $comment = $this->commentService->add($conversation, $request->user(), $input['body'] ?? null, $request->file('files') ?? []);

        return (new CommentResource($comment))->response()->setStatusCode(201);
    }

    /** Only the text. The files stay as they are. */
    public function update(Request $request, ActivityComment $comment): CommentResource
    {
        CommentGuard::requireChange($request->user(), $comment);
        $input = $request->validate([
            'body' => ['nullable', Rule::requiredIf($comment->files->isEmpty()), 'string', 'max:5000'],
        ], ['body.required' => self::EMPTY]);

        return new CommentResource($this->commentService->change($comment, $input['body'] ?? null));
    }

    public function destroy(Request $request, ActivityComment $comment): Response
    {
        CommentGuard::requireChange($request->user(), $comment);
        $this->commentService->remove($comment);

        return response()->noContent();
    }

    public function file(Request $request, ActivityComment $comment, File $file): FileResponse
    {
        CommentGuard::requireView($request->user(), $comment);
        abort_unless($comment->files->contains($file), 404);

        return $this->fileService->open($file);
    }

    /** Students only get their own. The others say which student they mean. */
    private function conversation(Request $request, Activity $activity, string $field): ActivityComment
    {
        $user = $request->user();
        ActivityGuard::requireView($user, $activity);
        $isStudent = $user->hasRole(UserRole::Student);
        $input = $request->validate([$field => ['nullable', Rule::requiredIf(! $isStudent), 'uuid'], 'class' => ['nullable', 'uuid']]);
        $student = $isStudent ? $user : User::withRole(UserRole::Student)->where('uuid', $input[$field])->firstOrFail();
        $conversation = $this->commentService->conversation($activity, $student, $input['class'] ?? null);
        CommentGuard::requireView($user, $conversation);

        return $conversation;
    }
}
