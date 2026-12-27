<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Service\MessageService;
use App\Service\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notificationService, private MessageService $messageService) {}

    public function index(Request $request)
    {
        return NotificationResource::collection($this->notificationService->latest($request->user()))
            ->additional([
                'unread' => $this->notificationService->unreadCount($request->user()),
                'unread_messages' => $this->messageService->unreadCount($request->user()),
            ]);
    }

    /** Without a list of uuids, all of them. */
    public function markRead(Request $request): Response
    {
        $this->notificationService->markRead($request->user(), $this->chosen($request));

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $this->notificationService->remove($request->user(), $this->chosen($request));

        return response()->noContent();
    }

    private function chosen(Request $request): ?array
    {
        return $request->validate(['uuids' => ['sometimes', 'array', 'min:1', 'max:200'], 'uuids.*' => ['uuid']])['uuids'] ?? null;
    }
}
