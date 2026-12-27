<?php

namespace App\Guard;

use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Support\Money;

/** Payments are for the cashiers and admins of the school. Registrars only see them: who approves an enrollment doesn't take the money. */
class PaymentGuard
{
    public static function requireHandle(User $user, TermEnrollment $enrollment): void
    {
        self::requireSchool($user, $enrollment->school_id);
        // Before it is approved, there is nothing to pay.
        abort_unless($enrollment->isForCashier(), 404);
    }

    /** One for something else than an enrollment. */
    public static function requireHandleOther(User $user, Payment $payment): void
    {
        self::requireSchool($user, $payment->school_id);
        abort_if($payment->student_id === null, 404);
    }

    public static function requirePayable(TermEnrollment $enrollment): void
    {
        self::requireOpen($enrollment);
        abort_unless($enrollment->canPay(), 409, 'This is paid already.');
    }

    /** Approved, and not paid with another semester. */
    public static function requireOpen(TermEnrollment $enrollment): void
    {
        abort_unless(in_array($enrollment->status, [EnrollmentStatus::Approved, EnrollmentStatus::Paid, EnrollmentStatus::Enrolled], true), 409,
            'The registrar is correcting this enrollment. It can be paid once it is approved again.');
        abort_if($enrollment->covered_by_id !== null, 409, 'The tuition of this semester was paid with an earlier enrollment. Open that one to receive what is left.');
    }

    /** Who is enrolled has paid the enrollment fee, and that stays so. */
    public static function requireVoidable(TermEnrollment $enrollment, Payment $payment): void
    {
        $stays = round($enrollment->paidSum() - (float) $payment->amount, 2);
        abort_if($enrollment->status === EnrollmentStatus::Enrolled && $payment->voided_at === null && ! $enrollment->isFeePaidWith($stays), 409, $enrollment->enrollment_fee === null
            ? "This student is enrolled, so at least one payment has to stay. This one can't be voided."
            : 'This student is enrolled, so the enrollment fee of '.Money::peso((float) $enrollment->enrollment_fee)." has to stay paid. This payment can't be voided.");
    }

    private static function requireSchool(User $user, int $schoolId): void
    {
        abort_unless($user->hasRole(UserRole::SuperAdmin) || ($user->hasRole(UserRole::SchoolCashier, UserRole::SchoolAdmin) && in_array($schoolId, $user->schoolIds(), true)), 403, 'This belongs to another school.');
    }
}
