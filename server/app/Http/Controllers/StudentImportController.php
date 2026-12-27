<?php

namespace App\Http\Controllers;

use App\Service\StudentImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Accounts for a whole list of students. The website sends the file twice: first to check it, then to save it. */
class StudentImportController extends Controller
{
    public function store(Request $request, StudentImportService $studentImportService): JsonResponse
    {
        $input = $request->validate([
            'file' => ['bail', 'required', 'file', 'extensions:csv,txt', 'max:2048'],
            'check' => ['required', 'boolean'],
            'school_uuid' => ['nullable', 'uuid'],
        ], [
            'file.extensions' => 'Use a CSV file. Open your list in Excel or Google Sheets and save it as CSV first.',
            'file.max' => 'This file is too big. The limit is 2 MB.',
        ]);

        return response()->json($studentImportService->import($request->user(), $request->file('file'), $input['school_uuid'] ?? null, $request->boolean('check')));
    }
}
