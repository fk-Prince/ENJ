<?php

namespace App\Models;

use App\Enums\Education;
use App\Enums\EmploymentType;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Staff details: teachers, cashiers, registrars and admins. Names and log in details are in User. */
class Personel extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id', 'role', 'employee_number', 'birth_date', 'phone', 'current_address', 'permanent_address', 'emergency_name', 'emergency_relationship', 'emergency_phone',
        'position', 'employment_type', 'hired_on', 'education', 'specialization', 'certificates', 'documents',
    ];

    protected $attributes = [
        'role' => 'teacher', 'birth_date' => null, 'phone' => null, 'current_address' => null, 'permanent_address' => null, 'emergency_name' => null, 'emergency_relationship' => null, 'emergency_phone' => null,
        'position' => null, 'employment_type' => null, 'hired_on' => null, 'education' => null, 'specialization' => null, 'certificates' => null, 'documents' => null,
    ];

    protected $casts = [
        'role' => UserRole::class, 'birth_date' => 'date:Y-m-d', 'employment_type' => EmploymentType::class, 'hired_on' => 'date:Y-m-d',
        'education' => Education::class, 'current_address' => 'array', 'permanent_address' => 'array', 'certificates' => 'array', 'documents' => 'array',
    ];

    // Needed to know what someone may do, see SchoolGuard.
    protected $with = ['schools'];

    /** The branches this person works at. Super admins have none, they look after all of them. */
    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(School::class, 'personel_school', 'personel_id', 'school_id')->orderBy('name');
    }

    /** The programs a teacher teaches. */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'personel_program', 'personel_id', 'program_id')->orderBy('name');
    }
}
