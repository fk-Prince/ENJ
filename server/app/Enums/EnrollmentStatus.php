<?php

namespace App\Enums;

/** How far an enrollment is. Only when it is enrolled, the student gets the account and the classes. */
enum EnrollmentStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Returned = 'returned';
    /** The student can pay now. */
    case Approved = 'approved';
    /** The registrar can enroll them. */
    case Paid = 'paid';
    case Enrolled = 'enrolled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Pending',
            self::Returned => 'Returned for correction',
            self::Approved => 'For payment',
            self::Paid => 'Paid',
            self::Enrolled => 'Enrolled',
        };
    }
}
