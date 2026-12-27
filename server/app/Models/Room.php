<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A room of a school with its chairs on a grid. A chair is its place, like "2-5": the second row from the front, the fifth from the left. */
class Room extends Model
{
    use BelongsToSchool, HasPublicId;

    protected $fillable = ['school_id', 'name', 'floor', 'rows_count', 'columns_count', 'chairs', 'is_active'];

    protected $attributes = ['floor' => null, 'is_active' => true];

    protected $casts = ['floor' => 'integer', 'rows_count' => 'integer', 'columns_count' => 'integer', 'chairs' => 'array', 'is_active' => 'boolean'];

    /** When classes use it, of every term. */
    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }
}
