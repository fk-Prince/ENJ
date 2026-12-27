<?php

namespace App\Http\Controllers;

use App\Enums\Shelf;
use App\Guard\FileGuard;
use App\Http\Resources\FileResource;
use App\Models\Course;
use App\Models\File;
use App\Service\FileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The Resources page: Locker, Uploaded files, School and Catalog. */
class FileController extends Controller
{
    public function __construct(private FileService $fileService) {}

    public function index(Request $request)
    {
        $input = $request->validate(['shelf' => ['required', Rule::in(['locker', 'uploads', 'school', 'catalog'])]]);

        return FileResource::collection($this->fileService->list($request->user(), $input['shelf']));
    }

    public function storeInLocker(Request $request): JsonResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => FileService::rules()]);
        $files = $this->fileService->storeInLocker($request->file('files'), $request->user());

        return FileResource::collection($files)->response()->setStatusCode(201);
    }

    public function addToLocker(Request $request, File $file): Response
    {
        FileGuard::requireView($request->user(), $file);
        $this->fileService->addToLocker($file, $request->user());

        return response()->noContent();
    }

    public function removeFromLocker(Request $request, File $file): Response
    {
        $this->fileService->removeFromLocker($file, $request->user());

        return response()->noContent();
    }

    public function share(Request $request): JsonResponse
    {
        $input = $request->validate([
            'file' => FileService::rules(),
            'shelf' => ['required', Rule::enum(Shelf::class)],
            'course_uuid' => ['bail', 'nullable', 'uuid', 'exists:courses,uuid'],
        ]);
        $shelf = Shelf::from($input['shelf']);
        $course = isset($input['course_uuid']) ? Course::firstWhere('uuid', $input['course_uuid']) : null;
        FileGuard::requireShare($request->user(), $shelf, $course);
        $file = $this->fileService->share($request->file('file'), $request->user(), $shelf, $course);

        return (new FileResource($file))->response()->setStatusCode(201);
    }

    /** Rename a shared file, or move it to another course. */
    public function updateShared(Request $request, File $file): FileResource
    {
        abort_unless($file->shared, 404);
        FileGuard::requireUnshare($request->user(), $file);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'course_uuid' => ['bail', 'nullable', 'uuid', 'exists:courses,uuid'],
        ]);
        $course = isset($input['course_uuid']) ? Course::firstWhere('uuid', $input['course_uuid']) : null;
        FileGuard::requireShare($request->user(), $file->shared->shelf, $course);

        return new FileResource($this->fileService->updateShared($file, $input['name'], $course));
    }

    public function unshare(Request $request, File $file): Response
    {
        FileGuard::requireUnshare($request->user(), $file);
        $this->fileService->unshare($file);

        return response()->noContent();
    }

    public function download(Request $request, File $file)
    {
        FileGuard::requireView($request->user(), $file);

        return $this->fileService->download($file);
    }
}
