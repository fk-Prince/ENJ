<?php

namespace App\Models;

use App\Casts\SchoolDateTime;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    use HasPublicId;

    protected $fillable = ['author_id', 'title', 'body', 'published_at'];

    protected $casts = ['published_at' => SchoolDateTime::class];
}
