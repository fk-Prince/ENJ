<?php

namespace App\Http\Controllers;

use App\Guard\MessageGuard;
use App\Http\Resources\MessageResource;
use App\Http\Resources\PersonResource;
use App\Models\File;
use App\Models\Message;
use App\Service\FileService;
use App\Service\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as FileResponse;

class MessageController extends Controller
{
    public function __construct(private MessageService $messageService, private FileService $fileService) {}

    public function index(Request $request)
    {
        $input = $request->validate(['box' => ['required', Rule::in(['inbox', 'sent'])], 'search' => ['nullable', 'string', 'max:100']]);

        return MessageResource::collection($this->messageService->listMessage($request->user(), $input['box'], $input['search'] ?? null));
    }

    public function show(Request $request, Message $message): MessageResource
    {
        MessageGuard::requireView($request->user(), $message);

        return new MessageResource($this->messageService->open($message, $request->user()));
    }

    public function file(Request $request, Message $message, File $file): FileResponse
    {
        MessageGuard::requireView($request->user(), $message);
        abort_unless($message->files->contains($file), 404);

        return $this->fileService->open($file);
    }

    public function contacts(Request $request)
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return PersonResource::collection($this->messageService->contacts($request->user(), $input['search'] ?? null));
    }

    public function store(Request $request): JsonResponse
    {
        $message = $this->messageService->send($request->user(), $request->validate([
            'recipient_uuid' => ['required', 'uuid'],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['nullable', 'required_without:files', 'string', 'max:5000'],
            'files' => ['sometimes', 'array', 'max:5'],
            'files.*' => FileService::mediaRules(),
        ]), $request->file('files') ?? []);

        return (new MessageResource($message))->response()->setStatusCode(201);
    }

    public function markRead(Request $request): Response
    {
        $input = $request->validate([...$this->chosen(), 'read' => ['required', 'boolean']]);
        $this->messageService->setRead($request->user(), $input['uuids'], $request->boolean('read'));

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $this->messageService->remove($request->user(), $request->validate($this->chosen())['uuids']);

        return response()->noContent();
    }

    private function chosen(): array
    {
        return ['uuids' => ['required', 'array', 'max:200'], 'uuids.*' => ['uuid']];
    }
}
