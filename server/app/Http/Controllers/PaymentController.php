<?php

namespace App\Http\Controllers;

use App\Enums\PricePlan;
use App\Guard\PaymentGuard;
use App\Http\Requests\ReceiveEnrollmentPaymentRequest;
use App\Http\Resources\EnrollmentPaymentResource;
use App\Models\Payment;
use App\Models\TermEnrollment;
use App\Service\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The Payments page of the cashier: what enrollments cost. The rest is in OtherPaymentController. */
class PaymentController extends Controller
{
    public const VOID = ['reason' => ['required', 'string', 'max:500']];

    public const VOID_MESSAGES = ['reason.required' => 'Enter why this payment is voided.'];

    public function __construct(private PaymentService $paymentService) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['nullable', Rule::in(['approved', 'paid', 'enrolled', 'balance'])],
            'term' => ['nullable', 'uuid'],
            'school' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return EnrollmentPaymentResource::collection($this->paymentService->listForCashier($request->user(), $input))
            ->additional(['meta' => ['counts' => $this->paymentService->countByStatus($request->user(), $input)]]);
    }

    public function show(Request $request, TermEnrollment $enrollment): EnrollmentPaymentResource
    {
        PaymentGuard::requireHandle($request->user(), $enrollment);

        return new EnrollmentPaymentResource($this->paymentService->withDetails($enrollment));
    }

    public function store(ReceiveEnrollmentPaymentRequest $request, TermEnrollment $enrollment): EnrollmentPaymentResource
    {
        return new EnrollmentPaymentResource($this->paymentService->receive($request->user(), $enrollment, $request->validated()));
    }

    /** How the tuition is paid. */
    public function updatePlan(Request $request, TermEnrollment $enrollment): EnrollmentPaymentResource
    {
        PaymentGuard::requireHandle($request->user(), $enrollment);
        $input = $request->validate(['price_plan' => ['required', Rule::enum(PricePlan::class)]], ['price_plan.required' => 'Choose how the tuition is paid.']);

        return new EnrollmentPaymentResource($this->paymentService->choosePlan($request->user(), $enrollment, PricePlan::from($input['price_plan'])));
    }

    public function void(Request $request, TermEnrollment $enrollment, Payment $payment): EnrollmentPaymentResource
    {
        PaymentGuard::requireHandle($request->user(), $enrollment);
        $input = $request->validate(self::VOID, self::VOID_MESSAGES);

        return new EnrollmentPaymentResource($this->paymentService->void($request->user(), $enrollment, $payment, $input['reason']));
    }
}
