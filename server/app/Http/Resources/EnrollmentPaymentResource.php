<?php

namespace App\Http\Resources;

use App\Enums\EnrollmentStatus;
use App\Models\TermEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An enrollment as the cashier sees it: who pays and how much. Nothing about their address, family, documents or grades.
 *
 * @mixin TermEnrollment
 */
class EnrollmentPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'can_pay' => $this->canPay(),
            'can_void' => $this->canVoid(),
            'can_change_plan' => $this->canChangePlan(),
            'name' => $this->studentName(),
            'student_number' => $this->student?->student->student_number,
            'student_type' => $this->student_type,
            'year_level' => $this->year_level,
            'term' => $this->term->only(['uuid', 'name']),
            'school' => $this->school->only(['uuid', 'name', 'code']),
            'program' => $this->program->only(['uuid', 'name', 'code', 'level']),
            'prices' => $this->program->prices(),
            'exams_per_term' => $this->program->exams_per_term,
            ...self::amounts($this->resource),
            'approved_at' => $this->approved_at,
            'paid_at' => $this->paid_at,
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }

    /** What it costs and what is paid. Also for the registrar. */
    public static function amounts(TermEnrollment $enrollment): array
    {
        return [
            'enrollment_fee' => $enrollment->enrollment_fee === null ? null : (float) $enrollment->enrollment_fee,
            'miscellaneous_fee' => $enrollment->miscellaneous_fee === null ? null : (float) $enrollment->miscellaneous_fee,
            'price_plan' => $enrollment->price_plan,
            'price' => $enrollment->price === null ? null : (float) $enrollment->price,
            'exams' => $enrollment->exams,
            'paid' => $enrollment->paidSum(),
            'left' => $enrollment->left(),
            'covered_by' => $enrollment->coveredBy ? ['uuid' => $enrollment->coveredBy->uuid, 'term' => $enrollment->coveredBy->term->name] : null,
        ];
    }

    /** Once they are enrolled, only what is paid above the enrollment fee. Which payment that can be is in PaymentGuard. */
    private function canVoid(): bool
    {
        return $this->status !== EnrollmentStatus::Enrolled || $this->paidSum() > (float) $this->enrollment_fee;
    }
}
