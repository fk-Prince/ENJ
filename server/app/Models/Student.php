<?php

namespace App\Models;

use App\Enums\StudentLevel;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Student details. Names and log in details are in User. */
class Student extends Model
{
    use BelongsToSchool;

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'school_id', 'student_number', 'level', 'year_level', 'birth_date', 'sex', 'address', 'phone', 'personal_email', 'lrn', 'guardian_name', 'guardian_relationship', 'guardian_phone'];

    protected $hidden = ['microsoft_password'];

    protected $attributes = [
        'year_level' => null, 'birth_date' => null, 'sex' => null, 'address' => null, 'phone' => null, 'personal_email' => null, 'lrn' => null, 'guardian_name' => null, 'guardian_relationship' => null, 'guardian_phone' => null, 'microsoft_password' => null,
    ];

    protected $casts = ['level' => StudentLevel::class, 'year_level' => 'integer', 'birth_date' => 'date:Y-m-d', 'address' => 'array', 'microsoft_password' => 'encrypted'];

    /** Their Microsoft account still has to be made, with the password that is kept for it. */
    public function awaitsMicrosoft(): bool
    {
        return $this->getRawOriginal('microsoft_password') !== null;
    }
}
