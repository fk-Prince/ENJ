<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in a user's bell menu. */
class Notification extends Model
{
    use HasPublicId;

    protected $fillable = ['text', 'sender_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    /** Who did it. Empty when that account is gone. */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
