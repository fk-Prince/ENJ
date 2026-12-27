<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Group extends Model
{
    use BelongsToSchool, HasPublicId;

    protected $fillable = ['school_id', 'name', 'description', 'is_active'];

    protected $attributes = ['is_active' => true, 'school_id' => null];

    protected $casts = ['is_active' => 'boolean'];

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members');
    }
}
