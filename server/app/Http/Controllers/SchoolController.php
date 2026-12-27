<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckSchoolRequest;
use App\Http\Requests\SaveSchoolRequest;
use App\Http\Resources\SchoolResource;
use App\Models\School;
use App\Models\SchoolDraft;
use App\Service\DocumentService;
use App\Service\SchoolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Only super admins change schools, see routes/api.php. They are never deleted, only made inactive. */
class SchoolController extends Controller
{
    public function __construct(private SchoolService $schoolService, private DocumentService $documentService) {}

    public function index(Request $request)
    {
        return SchoolResource::collection($this->schoolService->listSchool($request->user()));
    }

    /** One step of the form. The rules do all the work. Naming the school here is what loads it for them. */
    public function check(CheckSchoolRequest $request, ?School $school = null): Response
    {
        return response()->noContent();
    }

    /** With a draft_uuid, that draft becomes the school. */
    public function store(SaveSchoolRequest $request): JsonResponse
    {
        $draft = $request->filled('draft_uuid') ? SchoolDraft::where('uuid', $request->validate(['draft_uuid' => ['uuid']])['draft_uuid'])->firstOrFail() : null;

        return (new SchoolResource($this->schoolService->createSchool($request->school(), $draft)))->response()->setStatusCode(201);
    }

    public function update(SaveSchoolRequest $request, School $school): SchoolResource
    {
        return new SchoolResource($this->schoolService->updateSchool($school, $request->school()));
    }

    public function document(School $school, string $document)
    {
        return $this->documentService->download($school->documents, $document);
    }
}
