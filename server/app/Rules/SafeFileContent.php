<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** Looks inside the file, so a program or web page renamed to "homework.pdf" is refused. */
class SafeFileContent implements ValidationRule
{
    private const PROGRAMS = [
        'application/x-dosexec', 'application/x-msdownload', 'application/vnd.microsoft.portable-executable',
        'application/x-executable', 'application/x-pie-executable', 'application/x-sharedlib', 'application/x-mach-binary',
    ];

    /** Fine as plain text, for example code for a class. */
    private const CODE = ['text/html', 'text/x-php', 'application/x-httpd-php', 'text/x-shellscript', 'image/svg+xml'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $path = $value->getRealPath();
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        // Windows programs start with these two letters, also when finfo doesn't recognize the rest.
        $looksLikeProgram = file_get_contents($path, length: 2) === 'MZ';
        $isPlainText = in_array(strtolower($value->getClientOriginalExtension()), ['txt', 'csv'], true);

        if (in_array($type, self::PROGRAMS, true) || (! $isPlainText && ($looksLikeProgram || in_array($type, self::CODE, true)))) {
            $fail('This file is not what its name says it is.');
        }
    }
}
