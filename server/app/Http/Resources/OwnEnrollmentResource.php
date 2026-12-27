<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Models\CourseClass;
use App\Models\TermEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a student sees of their own enrollment: what is on their registration and assessment form, and their grades.
 * Not the documents, the notes of the registrar, or who approved it.
 *
 * @mixin TermEnrollment
 */
class OwnEnrollmentResource extends JsonResource
{
    private const SCHOOL = ['name', 'province', 'city', 'barangay', 'street', 'zip_code', 'phone', 'email'];

    private const INFO = ['address', 'phone', 'lrn', 'guardian_name', 'guardian_phone'];

    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'name' => $this->studentName(),
            'student' => ['student_number' => $this->student->student->student_number, 'email' => $this->student->email],
            'student_type' => $this->student_type,
            'year_level' => $this->year_level,
            'academic_status' => $this->academic_status,
            'section' => $this->section,
            'term' => ['name' => $this->term->name, 'starts_on' => $this->term->starts_on->toDateString(), 'ends_on' => $this->term->ends_on->toDateString()],
            'school' => $this->school->only(self::SCHOOL),
            'program' => $this->program->only(['name', 'level']),
            'info' => collect($this->info)->only(self::INFO),
            'classes' => $this->classes->toBase()->map(fn (CourseClass $class) => [
                ...$class->only(['uuid', 'code']),
                'course' => $class->course->only(['uuid', 'code', 'title', 'units']),
                'teacher' => $class->teacher?->name,
                'teacher_photo' => $class->teacher ? ['initials' => $class->teacher->initials, 'photo_url' => app(ImageStorage::class)->url($class->teacher->photo_path)] : null,
                'grades' => $class->grades,
                'schedules' => $class->schedules->map->time()->all(),
            ])->all(),
            ...EnrollmentPaymentResource::amounts($this->resource),
            'payments' => PaymentResource::collection($this->payments->whereNull('voided_at')->values()),
        ];
    }
}
