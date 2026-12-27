<?php

namespace App\Console\Commands;

use App\Service\FileService;
use Illuminate\Console\Command;

class PruneFiles extends Command
{
    protected $signature = 'files:prune';

    protected $description = 'Delete uploads that nobody has used for a day';

    public function handle(FileService $files): int
    {
        $this->info("Deleted {$files->prune()} unused files.");

        return self::SUCCESS;
    }
}
