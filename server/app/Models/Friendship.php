<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Friendship extends Model
{
    use HasPublicId;

    protected $fillable = ['requester_id', 'addressee_id', 'accepted_at'];

    protected $casts = ['accepted_at' => 'datetime'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function addressee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'addressee_id');
    }

    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $either) => $either->where('requester_id', $user->id)->orWhere('addressee_id', $user->id));
    }
}
