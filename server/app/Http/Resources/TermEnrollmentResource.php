<?php

namespace App\Http\Resources;

use App\Enums\EnrollmentStatus;
use App\Models\CreditedSubject;
use App\Models\TermEnrollment;
use App\Service\DocumentService;
use App\Service\EnrollmentSubjectService;
use App\Service\MicrosoftAccountService;
use App\Service\TermEnrollmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One student in one term. The list has only the first part, the rest is there after TermEnrollmentService::withDetails().
 *
 * @mixin TermEnrollment
 */
class TermEnrollmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $toFollow = collect($this->to_follow)->map(fn (array $row) => ['title' => $row['title'], 'due_on' => $row['due_on']])->sortBy('due_on')->values();

        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'can_change' => $this->canChange(),
            'step' => $this->step,
            'student_type' => $this->student_type,
            'year_level' => $this->year_level,
            'name' => $this->studentName(),
            'term' => $this->term->only(['uuid', 'name', 'is_open']),
            'school' => $this->school->only(['uuid', 'name', 'code']),
            'program' => $this->program->only(['uuid', 'name', 'code', 'level', 'years', 'max_units']),
            'student' => $this->student ? [...$this->student->only(['uuid', 'name', 'email']), 'student_number' => $this->student->student->student_number, 'awaits_microsoft' => $this->student->student->awaitsMicrosoft()] : null,
            'academic_status' => $this->academic_status,
            'section' => $this->section,
            'to_follow_count' => $toFollow->count(),
            'to_follow_due' => $toFollow->first()['due_on'] ?? null,
            'submitted_at' => $this->submitted_at,
            'approved_at' => $this->approved_at,
            'paid_at' => $this->paid_at,
            'enrolled_at' => $this->enrolled_at,
            'updated_at' => $this->updated_at,
            $this->mergeWhen($this->resource->relationLoaded('classes'), fn () => [
                // Someone new gets a Microsoft account by themselves. Otherwise the registrar types their school email.
                'makes_microsoft' => ! $this->student_id && app(MicrosoftAccountService::class)->isOn(),
                'info' => TermEnrollmentService::info($this->info),
                'previous_school' => TermEnrollmentService::previousSchool($this->previous_school),
                'credits' => $this->credits->map(fn (CreditedSubject $credit) => [
                    'course' => $credit->course->only(['uuid', 'code', 'title']), ...$credit->only(['title', 'grade', 'units']),
                ])->all(),
                ...$this->subjects(),
                'override_reason' => $this->override_reason,
                'documents' => DocumentService::forList($this->documents),
                'to_follow' => $toFollow->all(),
                'required_documents' => $this->student_type->documents(),
                'return_note' => $this->return_note,
                ...EnrollmentPaymentResource::amounts($this->resource),
                'payments' => PaymentResource::collection($this->payments),
                'created_by' => $this->creator?->name,
                'approved_by' => $this->approver?->name,
                'enrolled_by' => $this->enroller?->name,
            ]),
        ];
    }

    /** Once they are enrolled, nobody has to decide about problems anymore. */
    private function subjects(): array
    {
        $subjects = app(EnrollmentSubjectService::class);

        return [
            'classes' => $subjects->choices($this->resource, $this->classes),
            'problems' => $this->status === EnrollmentStatus::Enrolled || $this->classes->isEmpty() ? [] : $subjects->problems($this->resource, $this->classes),
        ];
    }
}
