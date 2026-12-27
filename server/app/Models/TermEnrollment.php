<?php

namespace App\Models;

use App\Enums\AcademicStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PricePlan;
use App\Enums\StudentType;
use App\Enums\UserRole;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The enrollment of one student in one term, from the draft of the registrar until they are enrolled.
 * What it says about the student goes to their own record then. The classes they are in are in the table "enrollments", see CourseClass.
 */
class TermEnrollment extends Model
{
    use BelongsToSchool, HasPublicId;

    private const FOR_CASHIER = [EnrollmentStatus::Approved, EnrollmentStatus::Paid, EnrollmentStatus::Enrolled];

    protected $fillable = [
        'student_id', 'term_id', 'school_id', 'program_id', 'student_type', 'year_level', 'status', 'step', 'info', 'previous_school', 'academic_status', 'section', 'override_reason',
        'documents', 'to_follow', 'return_note', 'created_by', 'submitted_at', 'approved_by', 'approved_at',
        'enrollment_fee', 'miscellaneous_fee', 'price_plan', 'price', 'exams', 'covered_by_id', 'paid_at', 'enrolled_by', 'enrolled_at',
    ];

    protected $attributes = [
        'status' => 'draft', 'step' => 1, 'student_id' => null, 'year_level' => null, 'info' => null, 'previous_school' => null, 'academic_status' => null, 'section' => null, 'override_reason' => null,
        'documents' => null, 'to_follow' => null, 'return_note' => null, 'submitted_at' => null, 'approved_by' => null, 'approved_at' => null,
        'enrollment_fee' => null, 'miscellaneous_fee' => null, 'price_plan' => null, 'price' => null, 'exams' => null, 'covered_by_id' => null, 'paid_at' => null, 'enrolled_by' => null, 'enrolled_at' => null,
    ];

    protected $casts = [
        'student_type' => StudentType::class, 'status' => EnrollmentStatus::class, 'academic_status' => AcademicStatus::class, 'year_level' => 'integer', 'step' => 'integer',
        'info' => 'array', 'previous_school' => 'array', 'documents' => 'array', 'to_follow' => 'array',
        'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'enrollment_fee' => 'decimal:2', 'miscellaneous_fee' => 'decimal:2', 'price_plan' => PricePlan::class, 'price' => 'decimal:2', 'exams' => 'integer', 'paid_at' => 'datetime', 'enrolled_at' => 'datetime',
    ];

    /** Null for someone new, until they are enrolled. */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** The classes that were chosen. The student is in them once they are enrolled. */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(CourseClass::class, 'term_enrollment_classes', 'term_enrollment_id', 'class_id');
    }

    /** Subjects of another school that count here. */
    public function credits(): HasMany
    {
        return $this->hasMany(CreditedSubject::class)->orderBy('id');
    }

    /** What the cashier received, also what was voided. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /** The earlier enrollment whose tuition also pays for this one. */
    public function coveredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'covered_by_id');
    }

    /** The later ones that the tuition of this one pays for. */
    public function covered(): HasMany
    {
        return $this->hasMany(self::class, 'covered_by_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function enroller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    /** The same as SchoolGuard::covers, for a list. */
    public function scopeManagedBy(Builder $query, User $office): void
    {
        $query->unless($office->hasRole(UserRole::SuperAdmin), fn (Builder $own) => $own->whereIn('school_id', $office->isOffice() ? $office->schoolIds() : []));
    }

    /** What the cashier sees: from approved on, and what was paid before it was returned. */
    public function scopeForCashier(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->whereIn('status', self::FOR_CASHIER)->orWhereHas('payments'));
    }

    /** What the student sees: from approved on, because the subjects and fees don't change after that. */
    public function scopeOwnedBy(Builder $query, User $student): void
    {
        $query->where('student_id', $student->id)->whereIn('status', self::FOR_CASHIER);
    }

    /** The same as the scope for the cashier. */
    public function isForCashier(): bool
    {
        return in_array($this->status, self::FOR_CASHIER, true) || $this->payments()->exists();
    }

    /** Paid enough to be enrolled, but not everything: something is left, or nobody chose yet how the tuition is paid. */
    public function scopeWithBalance(Builder $query): void
    {
        $paid = Payment::query()->valid()->selectRaw('coalesce(sum(amount), 0)')->whereColumn('term_enrollment_id', 'term_enrollments.id');
        $query->whereIn('status', [EnrollmentStatus::Paid, EnrollmentStatus::Enrolled])->whereNull('covered_by_id')->where(fn (Builder $any) => $any
            ->where(fn (Builder $chosen) => $chosen->whereNotNull('price')->where('price', '>', $paid))
            ->orWhere(fn (Builder $open) => $open->whereNull('price')->whereHas('program', fn (Builder $program) => $program->whereAny(array_map(fn (PricePlan $plan) => $plan->column(), PricePlan::cases()), '>', 0))));
    }

    /** What was paid, without what was voided. */
    public function paidSum(): float
    {
        return round((float) (array_key_exists('paid_sum', $this->attributes) ? $this->attributes['paid_sum'] : $this->payments()->valid()->sum('amount')), 2);
    }

    /** The whole tuition with this plan and the fees of when it was approved. Null: the program doesn't offer it. */
    public function tuition(PricePlan $plan): ?float
    {
        return $this->program->tuition($plan, round((float) $this->enrollment_fee + (float) $this->miscellaneous_fee, 2));
    }

    /** Null while nobody chose how the tuition is paid. */
    public function left(): ?float
    {
        return $this->price === null ? null : max(0.0, round((float) $this->price - $this->paidSum(), 2));
    }

    /** Is this enough to be enrolled? Without a fixed fee any payment is, and with 0 nothing is needed. */
    public function isFeePaidWith(float $paid): bool
    {
        return $this->enrollment_fee === null ? $paid > 0 : $paid >= (float) $this->enrollment_fee;
    }

    /** More can be received. Without prices only what is needed to be enrolled. */
    public function canPay(): bool
    {
        return in_array($this->status, self::FOR_CASHIER, true) && $this->covered_by_id === null
            && ($this->price === null ? $this->status === EnrollmentStatus::Approved || $this->canChangePlan() : $this->left() > 0);
    }

    /** There is another way to pay the tuition that doesn't cost less than what is paid, and no other semester is paid with this one. */
    public function canChangePlan(): bool
    {
        return in_array($this->status, self::FOR_CASHIER, true) && $this->covered_by_id === null
            && collect($this->program->plans())->contains(fn (PricePlan $plan) => $plan !== $this->price_plan && $this->tuition($plan) >= $this->paidSum())
            && ! $this->isCovering();
    }

    /** Another semester is paid with this one. */
    public function isCovering(): bool
    {
        return array_key_exists('covered_exists', $this->attributes) ? (bool) $this->attributes['covered_exists'] : $this->covered()->exists();
    }

    /** By name, as it was filled in or in their record, or by student number. The dashes can be left out. */
    public function scopeSearch(Builder $query, ?string $text): void
    {
        foreach (preg_split('/\s+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $number = str_replace('-', '', $like);
            $query->where(fn (Builder $any) => $any
                ->whereLike('info->first_name', $like)
                ->orWhereLike('info->last_name', $like)
                ->orWhereHas('student', fn (Builder $student) => $student->where(fn (Builder $name) => $name->whereLike('first_name', $like)->orWhereLike('last_name', $like)))
                ->when($number !== '%%', fn (Builder $either) => $either
                    ->orWhereHas('student.student', fn (Builder $student) => $student->whereRaw("replace(student_number, '-', '') ilike ?", [$number]))));
        }
    }

    /** From what was filled in, or else their record. Empty in a draft without a name. */
    public function studentName(): string
    {
        $info = $this->info ?? [];

        return trim(implode(' ', array_filter([$info['first_name'] ?? null, $info['last_name'] ?? null, $info['suffix'] ?? null]))) ?: ($this->student?->name ?? '');
    }

    /** Only while it isn't submitted, or once it was returned. */
    public function canChange(): bool
    {
        return in_array($this->status, [EnrollmentStatus::Draft, EnrollmentStatus::Returned], true);
    }
}
