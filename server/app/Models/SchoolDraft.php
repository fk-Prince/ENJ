<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/** A school that isn't finished yet. It is not in the list of schools, so nobody can be put in it. All super admins see it. */
class SchoolDraft extends Model
{
    use HasPublicId;

    protected $fillable = ['step', 'data', 'logo_path', 'documents'];

    protected $attributes = ['logo_path' => null, 'documents' => null];

    protected $casts = ['data' => 'array', 'documents' => 'array'];
}
