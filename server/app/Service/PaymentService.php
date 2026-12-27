<?php

namespace App\Service;

use App\Enums\EnrollmentStatus;
use App\Enums\PricePlan;
use App\Enums\UserRole;
use App\Guard\PaymentGuard;
use App\Models\Payment;
use App\Models\Program;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Repository\PaymentRepository;
use App\Repository\TermEnrollmentRepository;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What an enrollment costs and what is paid. The cashier receives the enrollment fee after approving, then the registrar goes on.
 * That fee is a part of the tuition. The rest can also be paid after the student is enrolled. All payments count to the one total. Other payments are in OtherPaymentService.
 */
class PaymentService
{
    private const NO_PLAN = ['price_plan' => null, 'price' => null, 'exams' => null];

    public function __construct(
        private PaymentRepository $paymentRepository,
        private TermEnrollmentRepository $termEnrollmentRepository,
        private NotificationService $notificationService,
    ) {}

    /** @param  array{status?: ?string, term?: ?string, school?: ?string, search?: ?string}  $filters */
    public function listForCashier(User $user, array $filters): LengthAwarePaginator
    {
        return $this->filtered($user, $filters)
            ->when($filters['status'] ?? null, fn ($query, $status) => $status === 'balance' ? $query->withBalance() : $query->where('status', $status))
            ->with(['term', 'school', 'program', 'coveredBy.term', 'student' => fn ($student) => $student->withoutEagerLoads()->with('student')])
            ->withSum(['payments as paid_sum' => fn ($payments) => $payments->valid()], 'amount')
            ->withExists('covered')
            ->latest('updated_at')->latest('id')
            ->paginate(50);
    }

    /** @return array<string, int> */
    public function countByStatus(User $user, array $filters): array
    {
        $counts = $this->filtered($user, $filters)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'approved' => (int) ($counts['approved'] ?? 0), 'paid' => (int) ($counts['paid'] ?? 0), 'enrolled' => (int) ($counts['enrolled'] ?? 0),
            'balance' => $this->filtered($user, $filters)->withBalance()->count(), 'all' => (int) $counts->sum(),
        ];
    }

    public function withDetails(TermEnrollment $enrollment): TermEnrollment
    {
        return $enrollment->load([
            'term', 'school', 'program', 'coveredBy.term', 'student' => fn ($student) => $student->withoutEagerLoads()->with('student'), ...self::paymentsWith(),
        ]);
    }

    /** The payments of an enrollment with the names of who received or voided them. */
    public static function paymentsWith(): array
    {
        $name = fn ($person) => $person->withoutEagerLoads();

        return ['payments' => fn ($payments) => $payments->with(['receiver' => $name, 'voider' => $name])];
    }

    /** @param  array{description: string, amount: string|float, method: string, reference?: ?string, receipt_number: string, paid_on: string, price_plan?: ?string}  $data */
    public function receive(User $by, TermEnrollment $enrollment, array $data): TermEnrollment
    {
        [$enrollment, $isNowPaid] = DB::transaction(function () use ($by, $enrollment, $data) {
            $enrollment = $this->lock($by, $enrollment);
            $before = $enrollment->status;
            if ($data['price_plan'] ?? null) {
                $this->setPlan($enrollment, PricePlan::from($data['price_plan']));
            }
            PaymentGuard::requirePayable($enrollment);
            $this->requireNotTooMuch($enrollment, (float) $data['amount']);
            $this->paymentRepository->receive($by, [...Arr::except($data, 'price_plan'), 'term_enrollment_id' => $enrollment->id, 'school_id' => $enrollment->school_id]);
            $this->settle($enrollment);

            return [$enrollment, $before === EnrollmentStatus::Approved && $enrollment->status === EnrollmentStatus::Paid];
        });
        $registrar = $enrollment->approved_by ?? $enrollment->created_by;
        if ($isNowPaid && $registrar && $registrar !== $by->id) {
            $this->notificationService->send([$registrar], "{$enrollment->studentName()} has paid. You can enroll them now");
        }

        return $this->withDetails($enrollment);
    }

    /** How the tuition is paid, without a payment. */
    public function choosePlan(User $by, TermEnrollment $enrollment, PricePlan $plan): TermEnrollment
    {
        return $this->withDetails(DB::transaction(function () use ($by, $enrollment, $plan) {
            $enrollment = $this->lock($by, $enrollment);
            $this->setPlan($enrollment, $plan);

            return $enrollment;
        }));
    }

    /** For a mistake, or money that was given back. Once the student is enrolled, the enrollment fee stays paid. */
    public function void(User $by, TermEnrollment $enrollment, Payment $payment, string $reason): TermEnrollment
    {
        return $this->withDetails(DB::transaction(function () use ($by, $enrollment, $payment, $reason) {
            $enrollment = $this->lock($by, $enrollment);
            $payment = $enrollment->payments()->whereKey($payment->id)->firstOrFail();
            PaymentGuard::requireVoidable($enrollment, $payment);
            $this->paymentRepository->void($by, $payment, $reason);

            return $this->settle($enrollment);
        }));
    }

    /**
     * What an enrollment costs when it is approved, copied from the program. Nothing when the tuition was paid with an earlier one.
     * The plan that was chosen before a correction stays when the program still has it. With only one price there is nothing to choose.
     */
    public function amounts(TermEnrollment $enrollment): array
    {
        if ($earlier = $this->coverOf($enrollment)) {
            return ['enrollment_fee' => 0, 'miscellaneous_fee' => 0, ...self::NO_PLAN, 'covered_by_id' => $earlier->id];
        }
        $program = $enrollment->program;
        $plans = $program->plans();
        $plan = match (true) {
            in_array($enrollment->price_plan, $plans, true) => $enrollment->price_plan,
            count($plans) === 1 => $plans[0],
            default => null,
        };

        return [
            'enrollment_fee' => $program->enrollment_fee, 'miscellaneous_fee' => $program->miscellaneous_fee,
            ...($plan ? $this->planFields($program, $plan, $program->tuition($plan, $program->fees())) : self::NO_PLAN), 'covered_by_id' => null,
        ];
    }

    /** While it is approved or paid: is enough paid to enroll them? A program without a fee needs at least one payment, one with 0 needs none. */
    public function settle(TermEnrollment $enrollment): TermEnrollment
    {
        if (! in_array($enrollment->status, [EnrollmentStatus::Approved, EnrollmentStatus::Paid], true)) {
            return $enrollment;
        }
        $isEnough = $enrollment->isFeePaidWith($enrollment->paidSum());

        return $this->termEnrollmentRepository->update($enrollment, [
            'status' => $isEnough ? EnrollmentStatus::Paid : EnrollmentStatus::Approved,
            'paid_at' => $isEnough ? ($enrollment->paid_at ?? now()) : null,
        ]);
    }

    /** Tells the cashiers of the school that someone comes to pay. */
    public function tellCashiers(TermEnrollment $enrollment): void
    {
        $this->notificationService->send(
            User::query()->withRole(UserRole::SchoolCashier)->where('is_active', true)->whereHas('personel.schools', fn ($school) => $school->whereKey($enrollment->school_id))->pluck('id'),
            "{$enrollment->studentName()} is approved and can pay now",
        );
    }

    /** The price is copied, so it stays when the program changes later. */
    private function setPlan(TermEnrollment $enrollment, PricePlan $plan): void
    {
        PaymentGuard::requireOpen($enrollment);
        if ($enrollment->price_plan === $plan) {
            return;
        }
        $price = $enrollment->tuition($plan);
        $paid = $enrollment->paidSum();
        $problem = match (true) {
            $price === null => "{$enrollment->program->name} has no price for this. Choose another way to pay the tuition.",
            $enrollment->isCovering() => "Another semester is paid with this enrollment already, so this can't be changed anymore.",
            $price < $paid => Money::peso($paid).' is paid already, and this costs only '.Money::peso($price).'. Choose another way to pay the tuition.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['price_plan' => $problem]);
        }
        $this->termEnrollmentRepository->update($enrollment, $this->planFields($enrollment->program, $plan, $price));
    }

    private function planFields(Program $program, PricePlan $plan, float $price): array
    {
        return ['price_plan' => $plan, 'price' => $price, 'exams' => $plan === PricePlan::Exam ? $program->exams_per_term : null];
    }

    private function requireNotTooMuch(TermEnrollment $enrollment, float $amount): void
    {
        $left = $enrollment->left();
        if ($left !== null && $amount > $left) {
            throw ValidationException::withMessages(['amount' => 'Only '.Money::peso($left).' is left to pay.']);
        }
        // Until it is known what the tuition is, only the fee can be received. Without a fixed fee or prices, that is up to the cashier.
        if ($left === null && $enrollment->enrollment_fee !== null && $enrollment->program->plans() && $amount > round((float) $enrollment->enrollment_fee - $enrollment->paidSum(), 2)) {
            throw ValidationException::withMessages(['price_plan' => 'This is more than the enrollment fee. Choose how the tuition is paid.']);
        }
    }

    /** The enrollment that paid the whole program, or the school year this semester is in. Locked, so its plan can't change at the same time. */
    private function coverOf(TermEnrollment $enrollment): ?TermEnrollment
    {
        if (! $enrollment->student_id) {
            return null;
        }
        $start = $enrollment->term->starts_on;
        $sameYear = fn ($term) => $term->where('starts_on', '>', $start->copy()->subMonthsNoOverflow(11)->toDateString())->where('starts_on', '<=', $start->toDateString());

        return TermEnrollment::where('student_id', $enrollment->student_id)->where('program_id', $enrollment->program_id)
            ->where('status', EnrollmentStatus::Enrolled)->whereKeyNot($enrollment->id)
            ->where(fn ($paid) => $paid->where('price_plan', PricePlan::Whole)->orWhere(fn ($year) => $year->where('price_plan', PricePlan::Year)->whereHas('term', $sameYear)))
            ->latest('enrolled_at')->latest('id')
            ->lockForUpdate()->first();
    }

    private function lock(User $by, TermEnrollment $enrollment): TermEnrollment
    {
        $enrollment = TermEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        PaymentGuard::requireHandle($by, $enrollment);

        return $enrollment;
    }

    private function filtered(User $user, array $filters): Builder
    {
        return TermEnrollment::forCashier()->search($filters['search'] ?? null)
            ->unless($user->hasRole(UserRole::SuperAdmin), fn ($query) => $query->whereIn('school_id', $user->schoolIds()))
            ->when($filters['term'] ?? null, fn ($query, $uuid) => $query->whereHas('term', fn ($term) => $term->where('uuid', $uuid)))
            ->when($filters['school'] ?? null, fn ($query, $uuid) => $query->whereHas('school', fn ($school) => $school->where('uuid', $uuid)));
    }
}
