<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\File;
use App\Models\Lesson;
use App\Models\Personel;
use App\Models\Photo;
use App\Models\School;
use App\Models\SchoolDraft;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Storage\CloudflareImageStorage;
use App\Storage\LocalImageStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MoveImagesToCloudflare extends Command
{
    protected $signature = 'images:to-cloudflare';

    protected $description = 'Copy the pictures, files and documents on this computer to Cloudflare R2. Run it after changing the R2 settings.';

    public function handle(LocalImageStorage $local, CloudflareImageStorage $cloudflare): int
    {
        if (! config('filesystems.disks.r2.bucket')) {
            $this->error('Fill in the R2_... settings in .env first.');

            return self::FAILURE;
        }

        $paths = collect([User::pluck('photo_path'), Course::pluck('cover_path'), Lesson::pluck('cover_path'), Photo::pluck('path'), School::pluck('logo_path'), SchoolDraft::pluck('logo_path')])->flatten()->filter()->unique();
        $copied = 0;
        $missing = [];
        foreach ($paths as $path) {
            if ($cloudflare->exists($path)) {
                continue;
            }
            $image = $local->get($path);
            if ($image === null) {
                $missing[] = $path;

                continue;
            }
            $cloudflare->put($path, $image);
            $copied++;
        }

        $documents = School::pluck('documents')->concat(SchoolDraft::pluck('documents'))->concat(Personel::pluck('documents'))->concat(TermEnrollment::pluck('documents'))->filter()->flatten(1)->pluck('value');
        $files = File::pluck('path');
        foreach (['r2' => $files, 'r2_portal' => $documents] as $bucket => $list) {
            foreach ($list as $path) {
                if (Storage::disk($bucket)->exists($path)) {
                    continue;
                }
                $from = collect(['local', 'r2'])->first(fn (string $disk) => Storage::disk($disk)->exists($path));
                if (! $from) {
                    $missing[] = $path;

                    continue;
                }
                Storage::disk($bucket)->writeStream($path, Storage::disk($from)->readStream($path));
                $copied++;
            }
        }

        $this->info("Copied {$copied} of {$paths->concat($files)->concat($documents)->count()} pictures, files and documents. The copies on this computer are kept.");
        foreach ($missing as $path) {
            $this->warn("Not found: {$path}");
        }

        return $missing ? self::FAILURE : self::SUCCESS;
    }
}
