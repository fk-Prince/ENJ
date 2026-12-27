<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\User;
use App\Repository\PaymentRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What students pay for something else than an enrollment. It never counts for one. Enrollments are in PaymentService. */
class OtherPaymentService
{
    public function __construct(private PaymentRepository $paymentRepository) {}

    /** @param  array{school?: ?string, search?: ?string}  $filters */
    public function listPayment(User $user, array $filters): LengthAwarePaginator
    {
        return Payment::whereNotNull('student_id')->searchOther($filters['search'] ?? null)
            ->unless($user->hasRole(UserRole::SuperAdmin), fn ($query) => $query->whereIn('school_id', $user->schoolIds()))
            ->when($filters['school'] ?? null, fn ($query, $uuid) => $query->whereHas('school', fn ($school) => $school->where('uuid', $uuid)))
            ->with($this->details())
            ->latest('id')
            ->paginate(50);
    }

    /**
     * Students of the schools of this person, also when their account is turned off: they can still owe something.
     *
     * @param  array{school?: ?string, search?: ?string}  $filters
     */
    public function listStudent(User $user, array $filters): Collection
    {
        return $this->students($user)->search($filters['search'] ?? null, withNumber: true)
            ->when($filters['school'] ?? null, fn ($query, $uuid) => $query->whereHas('student.school', fn ($school) => $school->where('uuid', $uuid)))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->limit(20)->get();
    }

    /** @param  array{student_uuid: string, description: string, amount: string|float, method: string, reference?: ?string, receipt_number: string, paid_on: string}  $data */
    public function receive(User $by, array $data): Payment
    {
        $student = $this->students($by)->firstWhere('uuid', $data['student_uuid']);
        if (! $student) {
            throw ValidationException::withMessages(['student_uuid' => 'Choose a student from the list.']);
        }

        return $this->paymentRepository->receive($by, [...Arr::except($data, 'student_uuid'), 'student_id' => $student->id, 'school_id' => $student->student->school_id])->load($this->details());
    }

    /** For a mistake, or money that was given back. */
    public function void(User $by, Payment $payment, string $reason): Payment
    {
        return DB::transaction(function () use ($by, $payment, $reason) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            return $this->paymentRepository->void($by, $payment, $reason);
        })->load($this->details());
    }

    private function students(User $user): Builder
    {
        return User::query()->withoutEagerLoads()->with('student.school')
            ->whereHas('student', fn ($student) => $student->unless($user->hasRole(UserRole::SuperAdmin), fn ($own) => $own->whereIn('school_id', $user->schoolIds())));
    }

    private function details(): array
    {
        $name = fn ($person) => $person->withoutEagerLoads();

        return ['school', 'student' => fn ($student) => $student->withoutEagerLoads()->with('student'), 'receiver' => $name, 'voider' => $name];
    }
}
