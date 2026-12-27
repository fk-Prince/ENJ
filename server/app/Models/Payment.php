<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money a cashier received: for an enrollment, or for something else of a student, like a uniform. Exactly one of the two is set. A mistake is voided with a reason, never changed or deleted. */
class Payment extends Model
{
    use BelongsToSchool, HasPublicId;

    protected $fillable = ['term_enrollment_id', 'student_id', 'school_id', 'description', 'amount', 'method', 'reference', 'receipt_number', 'paid_on', 'received_by', 'void_reason', 'voided_by', 'voided_at'];

    protected $attributes = ['term_enrollment_id' => null, 'student_id' => null, 'reference' => null, 'void_reason' => null, 'voided_by' => null, 'voided_at' => null];

    protected $casts = ['amount' => 'decimal:2', 'method' => PaymentMethod::class, 'paid_on' => 'date', 'voided_at' => 'datetime'];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(TermEnrollment::class, 'term_enrollment_id');
    }

    /** Only of a payment for something else. */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** What counts: everything that isn't voided. */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** One for something else, by who paid it, what it is for or the receipt. The dashes of a student number can be left out. */
    public function scopeSearchOther(Builder $query, ?string $text): void
    {
        foreach (preg_split('/\s+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $number = str_replace('-', '', $like);
            $query->where(fn (Builder $any) => $any
                ->whereLike('description', $like)
                ->orWhereLike('receipt_number', $like)
                ->orWhereHas('student', fn (Builder $student) => $student->where(fn (Builder $name) => $name->whereLike('first_name', $like)->orWhereLike('last_name', $like)))
                ->when($number !== '%%', fn (Builder $either) => $either
                    ->orWhereHas('student.student', fn (Builder $student) => $student->whereRaw("replace(student_number, '-', '') ilike ?", [$number]))));
        }
    }
}
