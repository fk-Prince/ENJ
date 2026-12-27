<?php

namespace App\Http\Controllers;

use App\Guard\PaymentGuard;
use App\Http\Requests\ReceiveOtherPaymentRequest;
use App\Http\Resources\OtherPaymentResource;
use App\Models\Payment;
use App\Models\User;
use App\Service\OtherPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What students pay for something else than an enrollment, like a uniform, an ID or a certificate. */
class OtherPaymentController extends Controller
{
    public function __construct(private OtherPaymentService $otherPaymentService) {}

    public function index(Request $request)
    {
        return OtherPaymentResource::collection($this->otherPaymentService->listPayment($request->user(), $this->filters($request)));
    }

    /** To choose who pays. */
    public function students(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->otherPaymentService->listStudent($request->user(), $this->filters($request))->map(fn (User $student) => [
            ...$student->only(['uuid', 'name']), 'student_number' => $student->student->student_number, 'school' => $student->student->school->only(['uuid', 'name', 'code']),
        ])]);
    }

    public function store(ReceiveOtherPaymentRequest $request): JsonResponse
    {
        return (new OtherPaymentResource($this->otherPaymentService->receive($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function void(Request $request, Payment $payment): OtherPaymentResource
    {
        PaymentGuard::requireHandleOther($request->user(), $payment);
        $input = $request->validate(PaymentController::VOID, PaymentController::VOID_MESSAGES);

        return new OtherPaymentResource($this->otherPaymentService->void($request->user(), $payment, $input['reason']));
    }

    private function filters(Request $request): array
    {
        return $request->validate(['school' => ['nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:100']]);
    }
}
