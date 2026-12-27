<?php

namespace App\Service;

use App\Models\File;
use App\Models\PortfolioItem;
use App\Models\User;
use App\Repository\PortfolioItemRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Work someone shows on their profile. */
class PortfolioService
{
    public function __construct(private PortfolioItemRepository $portfolioItemRepository, private FileService $fileService) {}

    public function listItem(User $person): Collection
    {
        return $person->portfolioItems()->with('file')->latest('id')->get();
    }

    /** A new file, or one the person uploaded before. Files of others stay out: showing them would share them. */
    public function add(User $user, ?UploadedFile $upload, ?string $fileUuid, ?string $note): PortfolioItem
    {
        return DB::transaction(function () use ($user, $upload, $fileUuid, $note) {
            $file = $upload ? $this->fileService->store($upload, $user) : File::where('uploaded_by', $user->id)->firstWhere('uuid', $fileUuid);

            if (! $file) {
                throw ValidationException::withMessages(['file_uuid' => 'Choose one of the files you uploaded yourself.']);
            }
            if ($user->portfolioItems()->where('file_id', $file->id)->exists()) {
                throw ValidationException::withMessages(['file_uuid' => 'This file is already in your portfolio.']);
            }

            return $this->portfolioItemRepository->create(['user_id' => $user->id, 'file_id' => $file->id, 'note' => $note])->load('file');
        });
    }

    public function updateItem(PortfolioItem $item, array $data): PortfolioItem
    {
        return $this->portfolioItemRepository->update($item, $data)->load('file');
    }

    /** Only takes it off the profile. The file stays in the locker or with the activity. */
    public function removeItem(PortfolioItem $item): void
    {
        $this->portfolioItemRepository->delete($item);
    }
}
