<?php

namespace App\Http\Controllers;

use App\Service\PlaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlaceController extends Controller
{
    public function __construct(private PlaceService $placeService) {}

    /** All cities with their ZIP code, by province. */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->placeService->cities()]);
    }

    public function barangays(Request $request): JsonResponse
    {
        $input = $request->validate(['province' => ['required', 'string'], 'city' => ['required', 'string']]);

        return response()->json(['data' => $this->placeService->barangaysOf($input['province'], $input['city'])]);
    }
}
