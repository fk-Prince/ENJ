<?php

namespace App\Enums;

enum UserRole: string
{
    case Student = 'student';
    case Teacher = 'teacher';
    case Parent = 'parent';
    /** Enrolls students of their school, and keeps the accounts of students and parents. */
    case SchoolRegistrar = 'school_registrar';

    /** Receives what students of their school pay. Sees nothing else of the students. */
    case SchoolCashier = 'school_cashier';

    /** Runs one school: courses, classes, announcements and the accounts of students, teachers and parents. */
    case SchoolAdmin = 'school_admin';
    /** Can do everything in every school, and is the only one who changes schools and accounts of the office. */
    case SuperAdmin = 'super_admin';

    public const ADMINS = [self::SchoolAdmin, self::SuperAdmin];

    /** Whoever looks after the students and classes of a school in the admin area. */
    public const OFFICE = [self::SchoolRegistrar, ...self::ADMINS];

    /** Everyone who works in the admin area. They log in with a User ID. */
    public const DESK = [self::SchoolCashier, ...self::OFFICE];

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Administrator',
            self::SchoolAdmin => 'Local School Administrator',
            default => ucwords(str_replace('_', ' ', $this->value)),
        };
    }

    public function isAdmin(): bool
    {
        return in_array($this, self::ADMINS, true);
    }
}
