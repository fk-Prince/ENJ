<?php

namespace App\Http\Controllers;

use App\Http\Resources\TermResource;
use App\Service\SummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The first page of the admin area. */
class SummaryController extends Controller
{
    public function __invoke(Request $request, SummaryService $summaryService): JsonResponse
    {
        $summary = $summaryService->forOffice($request->user());

        return response()->json(['data' => [...$summary, 'term' => $summary['term'] ? new TermResource($summary['term']) : null]]);
    }
}
