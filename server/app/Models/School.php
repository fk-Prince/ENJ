<?php

namespace App\Models;

use App\Enums\SchoolStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Personel, students, classes and groups belong to one. Super admins, courses and terms are there for all schools. */
class School extends Model
{
    use HasPublicId;

    protected $fillable = [
        'name', 'code', 'status', 'levels', 'logo_path', 'uses_enj_logo',
        'province', 'city', 'barangay', 'street', 'zip_code', 'latitude', 'longitude', 'phone', 'email', 'head_id',
        'floors_count', 'floor_area', 'rooms_count', 'capacity', 'building', 'lease_ends_on',
        'deped_school_id', 'permit_number', 'permit_expires_on', 'documents',
    ];

    protected $attributes = ['status' => 'active', 'uses_enj_logo' => false];

    protected $casts = [
        'status' => SchoolStatus::class, 'levels' => 'array', 'uses_enj_logo' => 'boolean', 'latitude' => 'float', 'longitude' => 'float',
        'floor_area' => 'float', 'lease_ends_on' => 'date:Y-m-d', 'permit_expires_on' => 'date:Y-m-d', 'documents' => 'array',
    ];

    /** Who runs it. This doesn't change what that person may do. */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_id');
    }

    public function personels(): BelongsToMany
    {
        return $this->belongsToMany(Personel::class, 'personel_school', 'school_id', 'personel_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function classes(): HasMany
    {
        return $this->hasMany(CourseClass::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }
}
