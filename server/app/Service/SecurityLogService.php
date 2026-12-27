<?php

namespace App\Service;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Who logged in and who changed which account, in storage/logs/security-*.log.
 * Never add passwords, or what someone typed as User ID: people sometimes type their password there.
 */
class SecurityLogService
{
    public function record(string $event, ?User $user = null, array $details = []): void
    {
        Log::channel('security')->info($event, [
            'user' => $user?->uuid,
            'by' => request()->user()?->uuid,
            'ip' => request()->ip(),
            ...$details,
        ]);
    }
}
