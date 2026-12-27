<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A picture on someone's profile. The profile photo itself is users.photo_path. */
class Photo extends Model
{
    use HasPublicId;

    protected $fillable = ['user_id', 'path', 'caption'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
