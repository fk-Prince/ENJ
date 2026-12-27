<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class Todo extends Model
{
    use HasPublicId;

    protected $fillable = ['user_id', 'text', 'done_at'];

    protected $casts = ['done_at' => 'datetime'];
}
