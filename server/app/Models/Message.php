<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Message extends Model
{
    use HasPublicId;

    protected $fillable = ['sender_id', 'recipient_id', 'subject', 'body', 'read_at', 'sender_removed_at', 'recipient_removed_at'];

    protected $attributes = ['read_at' => null, 'sender_removed_at' => null, 'recipient_removed_at' => null];

    protected $casts = ['read_at' => 'datetime', 'sender_removed_at' => 'datetime', 'recipient_removed_at' => 'datetime'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** Pictures, voice recordings, audio and video. */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'message_files')->orderBy('files.id');
    }

    /** What someone sees in their inbox. */
    public function scopeInboxOf(Builder $query, User $user): void
    {
        $query->where('recipient_id', $user->id)->whereNull('recipient_removed_at');
    }

    public function scopeSentBy(Builder $query, User $user): void
    {
        $query->where('sender_id', $user->id)->whereNull('sender_removed_at');
    }
}
