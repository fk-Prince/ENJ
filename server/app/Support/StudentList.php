<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Reads the CSV file of a list of students, as Excel or Google Sheets saves it. What is in the lines is checked in StudentImportService. */
class StudentList
{
    private const REQUIRED = ['first_name', 'last_name', 'email', 'program'];

    private const COLUMNS = [...self::REQUIRED, 'middle_name', 'suffix', 'year', 'group'];

    private const MAX_ROWS = 1000;

    /** @return array<int, array<string, string>> Every column of each student, by the number of the line in the file. */
    public static function read(UploadedFile $file): array
    {
        $lines = self::lines(self::text($file));
        // By the place in the line. Columns we don't know are left out.
        $columns = array_filter(array_map(self::column(...), reset($lines) ?: []));
        $lines = array_slice($lines, 1, preserve_keys: true);
        if ($missing = array_diff(self::REQUIRED, $columns)) {
            self::refuse('The first line of the file must name the columns. Missing: '.implode(', ', $missing).'. Use the template.');
        }
        if (! $lines) {
            self::refuse('There are no students in this file.');
        }
        if (count($lines) > self::MAX_ROWS) {
            self::refuse('This file has more than '.self::MAX_ROWS.' students. Split it into smaller files.');
        }

        $empty = array_fill_keys(self::COLUMNS, '');

        return array_map(fn (array $cells) => [...$empty, ...Arr::mapWithKeys($columns, fn (string $name, int $place) => [$name => $cells[$place] ?? ''])], $lines);
    }

    private static function text(UploadedFile $file): string
    {
        $text = $file->get();
        // Excel files have these, also when they are only renamed to .csv.
        if (str_contains($text, "\0")) {
            self::refuse('This is not a CSV file. Open your list in Excel or Google Sheets and save it as CSV first.');
        }
        // Excel on Windows doesn't always save as UTF-8.
        $text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');

        return str_replace(["\r\n", "\r"], "\n", Str::chopStart($text, "\u{FEFF}"));
    }

    /** @return array<int, array<string>> The cells of every line that has something in it. */
    private static function lines(string $text): array
    {
        // Excel uses the separator of the computer's language.
        $first = Str::before(ltrim($text), "\n");
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        $lines = [];
        $number = 1;
        for ($start = 0; ($cells = fgetcsv($stream, null, $separator, '"', '')) !== false; $start = $end) {
            $end = ftell($stream);
            $cells = array_map(fn (?string $cell) => Str::trim((string) $cell), $cells);
            if (implode('', $cells) !== '') {
                $lines[$number] = $cells;
            }
            // A cell between quotes can be more than one line long.
            $number += substr_count($text, "\n", $start, $end - $start);
        }
        fclose($stream);

        return $lines;
    }

    /** "First Name" is the column first_name. */
    private static function column(string $title): ?string
    {
        $plain = fn (string $name) => preg_replace('/[\s_]+/u', '', mb_strtolower($name));

        return Arr::first(self::COLUMNS, fn (string $column) => $plain($column) === $plain($title));
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
