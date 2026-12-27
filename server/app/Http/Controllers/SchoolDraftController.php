<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSchoolDraftRequest;
use App\Http\Resources\SchoolDraftResource;
use App\Models\SchoolDraft;
use App\Service\DocumentService;
use App\Service\SchoolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class SchoolDraftController extends Controller
{
    public function __construct(private SchoolService $schoolService, private DocumentService $documentService) {}

    public function index()
    {
        return SchoolDraftResource::collection($this->schoolService->listDraft());
    }

    public function store(SaveSchoolDraftRequest $request): JsonResponse
    {
        return (new SchoolDraftResource($this->schoolService->saveDraft(null, $request->draft())))->response()->setStatusCode(201);
    }

    public function update(SaveSchoolDraftRequest $request, SchoolDraft $draft): SchoolDraftResource
    {
        return new SchoolDraftResource($this->schoolService->saveDraft($draft, $request->draft()));
    }

    public function destroy(SchoolDraft $draft): Response
    {
        $this->schoolService->deleteDraft($draft);

        return response()->noContent();
    }

    public function document(SchoolDraft $draft, string $document)
    {
        return $this->documentService->download($draft->documents, $document);
    }
}
