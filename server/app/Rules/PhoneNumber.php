<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** A number that can exist in its country. Without a country code it is one from the Philippines. */
class PhoneNumber implements ValidationRule
{
    private const COUNTRY = 'PH';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/[^\d\s()+.\-]/', $value) || self::clean($value) === null) {
            $fail("This phone number isn't right. Check the country and the digits.");
        }
    }

    /** "0977 117 1913" becomes "+639771171913". Null when it is wrong or empty. */
    public static function clean(?string $value): ?string
    {
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($value ?? '', self::COUNTRY);
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) ? $util->format($number, PhoneNumberFormat::E164) : null;
    }
}
