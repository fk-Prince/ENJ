<?php

namespace App\Http\Controllers;

use App\Enums\PricePlan;
use App\Enums\StudentLevel;
use App\Http\Resources\ProgramResource;
use App\Models\Program;
use App\Service\ProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** The whole office sees the list, to choose from for a course or an enrollment. The rest is for super admins, see routes/api.php. */
class ProgramController extends Controller
{
    public function __construct(private ProgramService $programService) {}

    public function index()
    {
        return ProgramResource::collection($this->programService->listProgram());
    }

    public function show(Program $program): ProgramResource
    {
        return new ProgramResource($this->programService->details($program));
    }

    public function store(Request $request): JsonResponse
    {
        return (new ProgramResource($this->programService->createProgram($this->input($request))))->response()->setStatusCode(201);
    }

    public function update(Request $request, Program $program): ProgramResource
    {
        return new ProgramResource($this->programService->updateProgram($program, $this->input($request, $program)));
    }

    private function input(Request $request, ?Program $program = null): array
    {
        $required = $program ? 'sometimes' : 'required';
        $price = ['bail', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'];
        $hasExamPrice = ($request->has('prices.exam') ? $request->input('prices.exam') : $program?->price_per_exam) !== null;
        $knowsExams = $program?->exams_per_term !== null && ! $request->has('exams_per_term');

        return $request->validate([
            'name' => [$required, 'required', 'string', 'max:150', Rule::unique('programs')->ignore($program)],
            'code' => [$required, 'required', 'string', 'max:20', Rule::unique('programs')->ignore($program)],
            'level' => [$required, 'required', Rule::enum(StudentLevel::class)],
            'years' => [$required, 'required', 'numeric', 'integer', 'between:1,6'],
            // The most a student takes in one term, unless the registrar allows more.
            'max_units' => ['sometimes', 'required', 'numeric', 'integer', 'between:1,60'],
            // What a student pays before they are enrolled in a term. Empty: any amount is enough. 0: nothing.
            'enrollment_fee' => ['sometimes', 'bail', 'nullable', 'numeric', 'decimal:0,2', 'between:0,1000000'],
            'miscellaneous_fee' => ['sometimes', 'bail', 'nullable', 'numeric', 'decimal:0,2', 'between:0,1000000'],
            // The whole tuition with both fees in it, or one exam without them. Only the ones with a price can be chosen.
            'prices' => ['sometimes', 'array:'.implode(',', array_column(PricePlan::cases(), 'value'))],
            ...Arr::mapWithKeys(PricePlan::cases(), fn (PricePlan $plan) => ["prices.{$plan->value}" => $price]),
            'exams_per_term' => ['bail', Rule::requiredIf($hasExamPrice && ! $knowsExams), 'nullable', 'numeric', 'integer', 'between:1,8'],
            'description' => ['nullable', 'string', 'max:2000'],
            // Turned off instead of deleted, so its courses stay together.
            'is_active' => ['sometimes', 'boolean'],
            // A new program can come with courses: new ones, and ones from other programs. Later they are managed one by one.
            ...($program ? [] : [
                'courses' => ['nullable', 'array', 'list', 'max:50'],
                'courses.*.uuid' => ['bail', 'nullable', 'uuid', 'distinct', Rule::exists('courses', 'uuid')->where('is_active', true)],
                'courses.*.code' => ['bail', 'required_without:courses.*.uuid', 'nullable', 'string', 'max:30', 'distinct:ignore_case', Rule::unique('courses', 'code')],
                'courses.*.title' => ['required_without:courses.*.uuid', 'nullable', 'string', 'max:150'],
                'courses.*.units' => ['bail', 'nullable', ...CourseController::UNITS],
            ]),
        ], [...CourseController::UNIT_MESSAGES, 'level.required' => 'Choose a type.', 'years.required' => 'Enter how many years it takes.', 'max_units.required' => 'Enter the most units in a term.', 'prices.*.gt' => 'Enter an amount above 0, or leave it empty.', 'exams_per_term.required' => 'Enter how many exams or quarters a semester has.'], ['code' => 'short name']);
    }
}
