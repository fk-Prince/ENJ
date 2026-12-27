<?php

namespace App\Http\Controllers;

use App\Http\Resources\TermResource;
use App\Service\KpiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The numbers on Home. Not for registrars, because they are about grades. */
class KpiController extends Controller
{
    public function __invoke(Request $request, KpiService $kpiService): JsonResponse
    {
        $kpis = $kpiService->forAdmin($request->user());

        return response()->json(['data' => [...$kpis, 'term' => $kpis['term'] ? new TermResource($kpis['term']) : null]]);
    }
}
