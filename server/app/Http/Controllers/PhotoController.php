<?php

namespace App\Http\Controllers;

use App\Contracts\ImageStorage;
use App\Guard\ProfileGuard;
use App\Http\Resources\PhotoResource;
use App\Models\Photo;
use App\Models\User;
use App\Service\GalleryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PhotoController extends Controller
{
    public function __construct(private GalleryService $galleryService, private ImageStorage $imageStorage) {}

    public function index(Request $request, User $user)
    {
        ProfileGuard::requirePart($request->user(), $user, 'show_photos');

        return PhotoResource::collection($this->galleryService->listPhoto($user));
    }

    public function image(Request $request, Photo $photo)
    {
        ProfileGuard::requirePart($request->user(), $photo->user, 'show_photos');

        return $this->imageStorage->response($photo->path);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'photos' => ['required', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,png,webp', 'max:4096'],
        ]);

        return PhotoResource::collection($this->galleryService->add($request->user(), $request->file('photos')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Photo $photo): PhotoResource
    {
        ProfileGuard::requireOwn($request->user(), $photo);

        return new PhotoResource($this->galleryService->updatePhoto($photo, $request->validate(['caption' => ['present', 'nullable', 'string', 'max:200']])));
    }

    /** Admins can remove a picture that doesn't belong on a school website. */
    public function destroy(Request $request, Photo $photo): Response
    {
        ProfileGuard::requireRemove($request->user(), $photo);
        $this->galleryService->deletePhoto($photo);

        return response()->noContent();
    }
}
