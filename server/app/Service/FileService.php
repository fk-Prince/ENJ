<?php

namespace App\Service;

use App\Enums\MediaKind;
use App\Enums\Shelf;
use App\Models\Course;
use App\Models\File;
use App\Models\Submission;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Repository\FileRepository;
use App\Rules\SafeFileContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploads are private: in Cloudflare R2, or on this computer until its settings are filled in.
 * People only get them after the server checked that they may.
 */
class FileService
{
    public function __construct(private FileRepository $fileRepository) {}

    /** Validation rules for one uploaded file. */
    public static function rules(?array $extensions = null): array
    {
        return ['required', 'file', 'max:'.config('elms.max_upload_mb') * 1024, 'extensions:'.implode(',', $extensions ?? config('elms.upload_extensions')), new SafeFileContent];
    }

    /** The same for files in a message, which are shown or played right there. Some MP3s are only known as octet-stream. */
    public static function mediaRules(): array
    {
        return [...self::rules(MediaKind::extensions()), 'mimetypes:image/*,audio/*,video/*,application/ogg,application/octet-stream'];
    }

    /** For comments: documents, and everything a message can have. */
    public static function attachmentRules(): array
    {
        return self::rules([...config('elms.upload_extensions'), ...MediaKind::extensions()]);
    }

    /** @param  string  $shelf  locker, uploads, school or catalog */
    public function list(User $user, string $shelf): Collection
    {
        $files = File::with(['shared.course', 'submission.activity.course', 'submissionVersion.submission.activity.course'])
            ->withExists(['keepers as in_locker' => fn ($keepers) => $keepers->whereKey($user->id)]);

        match ($shelf) {
            'locker' => $files->join('locker_items', 'locker_items.file_id', '=', 'files.id')
                ->where('locker_items.user_id', $user->id)
                ->addSelect('locker_items.added_at'),
            'uploads' => $files->joinSub($this->submittedBy($user), 'submitted', 'submitted.file_id', '=', 'files.id')
                ->addSelect('submitted.submitted_at as added_at'),
            default => $files->join('shared_files', 'shared_files.file_id', '=', 'files.id')
                ->whereHas('shared', fn ($shared) => $shared->where('shelf', $shelf)->visibleTo($user))
                ->addSelect('shared_files.created_at as added_at'),
        };

        return $files->orderByDesc('added_at')->orderByDesc('files.id')->limit(500)->get();
    }

    /** The files of their newest and earlier submissions, with the date of each. */
    private function submittedBy(User $user): Builder
    {
        return Submission::where('student_id', $user->id)->select('file_id', 'submitted_at')->unionAll(
            SubmissionVersion::join('submissions', 'submissions.id', '=', 'submission_versions.submission_id')
                ->where('submissions.student_id', $user->id)->select('submission_versions.file_id', 'submission_versions.submitted_at'));
    }

    public function store(UploadedFile $upload, User $user): File
    {
        $this->checkSpace($upload, $user);
        $extension = strtolower($upload->getClientOriginalExtension());
        $name = Str::limit(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 200, '') ?: 'File';

        return $this->fileRepository->create([
            'uploaded_by' => $user->id,
            'name' => "{$name}.{$extension}",
            'path' => $upload->storeAs('files', Str::uuid().".{$extension}", self::diskName()),
            'mime_type' => $upload->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => $upload->getSize(),
        ]);
    }

    /** Shows a picture or plays a recording, anything else is downloaded. Players ask for it in parts, so people can skip ahead. */
    public function open(File $file): Response
    {
        $disk = $this->disk();
        abort_unless($disk->exists($file->path), 404);
        $headers = ['Content-Type' => MediaKind::mimeType($file->name)];

        if (self::diskName() === 'r2') {
            return redirect()->away($disk->temporaryUrl($file->path, now()->addHour(), [
                'ResponseContentType' => $headers['Content-Type'],
                'ResponseContentDisposition' => MediaKind::of($file->name) ? 'inline' : HeaderUtils::makeDisposition('attachment', $file->name, str_replace('%', '', Str::ascii($file->name))),
            ]));
        }

        return MediaKind::of($file->name)
            ? response()->file($disk->path($file->path), $headers)
            : response()->download($disk->path($file->path), $file->name, $headers);
    }

    public function download(File $file): StreamedResponse
    {
        $disk = $this->disk();
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, $file->name, ['Content-Type' => 'application/octet-stream']);
    }

    /** Keeps one account from filling the storage. */
    private function checkSpace(UploadedFile $upload, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $used = (int) File::where('uploaded_by', $user->id)->sum('size_bytes');
        abort_if($used + $upload->getSize() > config('elms.max_storage_mb') * 1024 * 1024, 422, 'Your storage is full. Remove some files from your locker and try again tomorrow.');
    }

    /** @param  array<UploadedFile>  $uploads */
    public function storeInLocker(array $uploads, User $user): Collection
    {
        return DB::transaction(fn () => collect($uploads)->map(function (UploadedFile $upload) use ($user) {
            $file = $this->store($upload, $user);
            $this->fileRepository->addToLocker($file, $user);

            return $file;
        }));
    }

    public function addToLocker(File $file, User $user): void
    {
        $this->fileRepository->addToLocker($file, $user);
    }

    /** The file itself is deleted a day later by files:prune, so removing can be undone. */
    public function removeFromLocker(File $file, User $user): void
    {
        $this->fileRepository->removeFromLocker($file, $user);
    }

    public function share(UploadedFile $upload, User $user, Shelf $shelf, ?Course $course): File
    {
        return DB::transaction(function () use ($upload, $user, $shelf, $course) {
            $file = $this->store($upload, $user);
            $this->fileRepository->share($file, $shelf, $course?->id);

            return $file;
        });
    }

    /** The file type at the end of the name can't be changed. */
    public function updateShared(File $file, string $name, ?Course $course): File
    {
        $extension = '.'.pathinfo($file->name, PATHINFO_EXTENSION);
        $name = Str::endsWith(Str::lower($name), $extension) ? Str::substr($name, 0, -Str::length($extension)) : $name;

        return $this->fileRepository->updateShared($file, $name.$extension, $course?->id)->load('shared.course');
    }

    /** People who saved the file in their locker keep it. */
    public function unshare(File $file): void
    {
        $this->fileRepository->unshare($file);
    }

    /** Deletes files that nothing points to anymore and that were not touched for a day. */
    public function prune(): int
    {
        $count = 0;

        File::unused()->where('updated_at', '<', now()->subDay())->eachById(function (File $file) use (&$count) {
            $this->fileRepository->delete($file);
            $this->disk()->delete($file->path);
            $count++;
        });

        return $count;
    }

    private static function diskName(): string
    {
        return config('filesystems.disks.r2.bucket') ? 'r2' : 'local';
    }

    private function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk(self::diskName());
    }
}
