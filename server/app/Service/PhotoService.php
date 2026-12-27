<?php

namespace App\Service;

use App\Contracts\ImageStorage;
use App\Models\User;
use App\Repository\UserRepository;

/** Profile photos. */
class PhotoService
{
    public function __construct(private UserRepository $userRepository, private ImageStorage $imageStorage) {}

    /** @param  string  $image  The contents of the image. */
    public function change(User $user, string $image, string $type = 'webp'): void
    {
        $old = $user->photo_path;
        $this->userRepository->changePhoto($user, $this->imageStorage->save('photos', $image, $type));
        $this->imageStorage->delete($old);
    }
}
