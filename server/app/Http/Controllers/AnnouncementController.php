<?php

namespace App\Http\Controllers;

use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use App\Service\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementService $announcementService) {}

    public function index(Request $request)
    {
        return AnnouncementResource::collection($this->announcementService->listAnnouncement($request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $announcement = $this->announcementService->createAnnouncement($request->user(), $request->validate($this->rules('required')));

        return (new AnnouncementResource($announcement))->response()->setStatusCode(201);
    }

    public function update(Request $request, Announcement $announcement): AnnouncementResource
    {
        return new AnnouncementResource($this->announcementService->updateAnnouncement($announcement, $request->validate($this->rules('sometimes'))));
    }

    public function destroy(Announcement $announcement): Response
    {
        $this->announcementService->deleteAnnouncement($announcement);

        return response()->noContent();
    }

    private function rules(string $required): array
    {
        return [
            'title' => [$required, 'string', 'max:150'],
            'body' => [$required, 'string', 'max:10000'],
            'published_at' => ['sometimes', 'date'],
        ];
    }
}
