<?php

namespace App\Http\Controllers;

use App\Http\Resources\TermResource;
use App\Models\Term;
use App\Service\TermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Admins change terms, registrars only look. See routes/api.php. */
class TermController extends Controller
{
    public function __construct(private TermService $termService) {}

    public function index()
    {
        return TermResource::collection($this->termService->listTerm());
    }

    public function store(Request $request): JsonResponse
    {
        return (new TermResource($this->termService->createTerm($this->input($request))))->response()->setStatusCode(201);
    }

    public function update(Request $request, Term $term): TermResource
    {
        return new TermResource($this->termService->updateTerm($term, $this->input($request, $term)));
    }

    public function destroy(Term $term): Response
    {
        $this->termService->deleteTerm($term);

        return response()->noContent();
    }

    private function input(Request $request, ?Term $term = null): array
    {
        $required = $term ? 'sometimes' : 'required';
        // Changing only one of the dates is checked against the other one.
        $request->mergeIfMissing(['starts_on' => $term?->starts_on->toDateString(), 'ends_on' => $term?->ends_on->toDateString()]);

        return $request->validate([
            'name' => [$required, 'required', 'string', 'max:50', Rule::unique('terms')->ignore($term)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            'is_open' => ['sometimes', 'boolean'],
        ], [], ['starts_on' => 'first day', 'ends_on' => 'last day']);
    }
}
