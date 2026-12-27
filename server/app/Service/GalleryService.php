<?php

namespace App\Service;

use App\Contracts\ImageStorage;
use App\Models\Photo;
use App\Models\User;
use App\Repository\PhotoRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The Photos page of a profile. People get the pictures through PhotoController@image, which checks who may see them. */
class GalleryService
{
    public const LIMIT = 100;

    public function __construct(private PhotoRepository $photoRepository, private ImageStorage $imageStorage) {}

    public function listPhoto(User $person): Collection
    {
        return $person->photos()->latest('id')->get();
    }

    /** @param  array<UploadedFile>  $uploads */
    public function add(User $user, array $uploads): Collection
    {
        abort_if($user->photos()->count() + count($uploads) > self::LIMIT, 422, 'You can keep up to '.self::LIMIT.' photos. Remove some first.');

        return DB::transaction(fn () => collect($uploads)->map(fn (UploadedFile $upload) => $this->photoRepository->create([
            'user_id' => $user->id,
            'path' => $this->imageStorage->save(ImageStorage::PRIVATE_FOLDER, $upload->get(), $upload->extension()),
        ])));
    }

    public function updatePhoto(Photo $photo, array $data): Photo
    {
        return $this->photoRepository->update($photo, $data);
    }

    public function deletePhoto(Photo $photo): void
    {
        $this->photoRepository->delete($photo);
        $this->imageStorage->delete($photo->path);
    }
}
