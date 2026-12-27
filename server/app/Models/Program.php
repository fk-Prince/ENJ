<?php

namespace App\Models;

use App\Enums\PricePlan;
use App\Enums\StudentLevel;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Something the institute offers, like Cookery NC II. It has courses, but doesn't belong to a school or a term. */
class Program extends Model
{
    use HasPublicId;

    protected $fillable = ['name', 'code', 'level', 'years', 'max_units', 'enrollment_fee', 'miscellaneous_fee', 'price_per_exam', 'exams_per_term', 'price_per_term', 'price_per_year', 'price_whole', 'description', 'is_active'];

    protected $attributes = [
        'max_units' => 24, 'enrollment_fee' => null, 'miscellaneous_fee' => null, 'price_per_exam' => null, 'exams_per_term' => null, 'price_per_term' => null, 'price_per_year' => null, 'price_whole' => null, 'is_active' => true,
    ];

    protected $casts = [
        'level' => StudentLevel::class, 'max_units' => 'integer', 'enrollment_fee' => 'decimal:2', 'miscellaneous_fee' => 'decimal:2', 'price_per_exam' => 'decimal:2', 'exams_per_term' => 'integer',
        'price_per_term' => 'decimal:2', 'price_per_year' => 'decimal:2', 'price_whole' => 'decimal:2', 'is_active' => 'boolean',
    ];

    /** A course like English can be in several programs. */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)->orderByDesc('is_active')->orderBy('title');
    }

    /** The parts of the tuition that aren't exams. */
    public function fees(): float
    {
        return round((float) $this->enrollment_fee + (float) $this->miscellaneous_fee, 2);
    }

    /** @return array<string, ?float> The price of each way to pay the tuition, as entered: for exams that of one, without the fees. Null: not offered. */
    public function prices(): array
    {
        return collect(PricePlan::cases())->mapWithKeys(fn (PricePlan $plan) => [$plan->value => $this->{$plan->column()} === null ? null : (float) $this->{$plan->column()}])->all();
    }

    /** The whole tuition with this plan, for an enrollment with these fees: they come with the exams, and are in the other prices already. Null: not offered. */
    public function tuition(PricePlan $plan, float $fees): ?float
    {
        $price = $this->prices()[$plan->value];

        return match (true) {
            $price === null => null,
            $plan === PricePlan::Exam => round($fees + $price * $this->exams_per_term, 2),
            default => max($price, $fees),
        };
    }

    /** @return array<PricePlan> The ways to pay it has a price for. */
    public function plans(): array
    {
        return array_values(array_filter(PricePlan::cases(), fn (PricePlan $plan) => $this->{$plan->column()} !== null));
    }
}
