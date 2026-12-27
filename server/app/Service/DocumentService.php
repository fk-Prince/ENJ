<?php

namespace App\Service;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Papers of a school, of someone who works there, or of an enrollment, like a permit, a contract or a birth certificate.
 * They are in the JSON column "documents": a title, as value the path of the file, and for schools the day it expires.
 * The files are in the portal's bucket of Cloudflare R2, or on this computer until its settings are filled in. They only come through the server:
 * those of an enrollment for whoever may manage it, see TermEnrollmentGuard, the others for admins.
 */
class DocumentService
{
    public const FIELDS = ['documents', 'removed_documents'];

    private const LIMIT = 20;

    private const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp'];

    /** New ones have a file. The others have an id, and can get another title. What isn't mentioned stays as it is. */
    public static function rules(): array
    {
        return [
            'documents' => ['sometimes', 'array', 'max:'.self::LIMIT],
            'documents.*.id' => ['nullable', 'uuid'],
            'documents.*.title' => ['required', 'string', 'max:100'],
            'documents.*.expires_on' => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01'],
            'documents.*.file' => ['required_without:documents.*.id', ...array_slice(FileService::rules(self::EXTENSIONS), 1)],
            'removed_documents' => ['sometimes', 'array'],
            'removed_documents.*' => ['uuid'],
        ];
    }

    /** What the website gets to see: everything but the path. */
    public static function forList(?array $documents): array
    {
        return array_map(fn (array $document) => [
            'id' => $document['id'], 'title' => $document['title'], 'name' => $document['name'], 'size_bytes' => $document['size_bytes'],
            'expires_on' => $document['expires_on'] ?? null,
        ], $documents ?? []);
    }

    /**
     * Saves someone or something together with its documents, so either everything is saved or nothing.
     * The owner is read again and locked first, so two people saving at the same time don't lose each other's files.
     *
     * @template TResult
     *
     * @param  Model|null  $owner  What has the documents now. Null when it is new.
     * @param  Closure(array, Model|null): TResult  $save  Gets ['documents' => [...]], or nothing when they stay the same, and the owner as it is now.
     * @return TResult
     */
    public function save(?Model $owner, array $data, Closure $save): mixed
    {
        $rows = collect($data['documents'] ?? []);
        $removed = $data['removed_documents'] ?? [];
        $stored = [];
        try {
            [$result, $gone] = DB::transaction(function () use ($owner, $rows, $removed, $save, &$stored) {
                $owner = $owner?->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
                if ($rows->isEmpty() && ! $removed) {
                    return [$save([], $owner), []];
                }
                $old = collect($owner?->documents);
                $changes = $rows->whereNotNull('id')->keyBy('id')->map(fn (array $row) => [...Arr::whereNotNull(Arr::only($row, 'title')), ...Arr::only($row, 'expires_on')]);
                $kept = $old->whereNotIn('id', $removed)->map(fn (array $document) => [...$document, ...$changes[$document['id']] ?? []]);
                $new = $rows->whereNotNull('file');
                if ($kept->count() + $new->count() > self::LIMIT) {
                    throw ValidationException::withMessages(['documents' => 'You can keep up to '.self::LIMIT.' documents. Remove some first.']);
                }
                foreach ($new as $row) {
                    $stored[] = [...$this->store($row['title'] ?? '', $row['file']), 'expires_on' => $row['expires_on'] ?? null];
                }

                return [$save(['documents' => [...$kept->values(), ...$stored]], $owner), $old->whereIn('id', $removed)];
            });
        } catch (Throwable $problem) {
            $this->delete(collect($stored));

            throw $problem;
        }
        $this->delete($gone);

        return $result;
    }

    public function download(?array $documents, string $id): StreamedResponse
    {
        $document = collect($documents)->firstWhere('id', $id);
        abort_unless($document && $this->disk()->exists($document['value']), 404);

        return $this->disk()->download($document['value'], $document['name'], ['Content-Type' => 'application/octet-stream']);
    }

    /** @param  iterable<array>|null  $documents */
    public function delete(?iterable $documents): void
    {
        foreach ($documents ?? [] as $document) {
            $this->disk()->delete($document['value']);
        }
    }

    private function store(string $title, UploadedFile $upload): array
    {
        $id = (string) Str::uuid();
        $extension = strtolower($upload->getClientOriginalExtension());
        $name = Str::limit(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 200, '') ?: 'Document';
        $path = "documents/{$id}.{$extension}";
        $this->disk()->putFileAs('documents', $upload, "{$id}.{$extension}");

        return ['id' => $id, 'title' => $title, 'value' => $path, 'name' => "{$name}.{$extension}", 'size_bytes' => $upload->getSize()];
    }

    private function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk(config('filesystems.disks.r2_portal.bucket') ? 'r2_portal' : 'local');
    }
}
