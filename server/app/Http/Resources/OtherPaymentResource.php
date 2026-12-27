<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * A payment for something else than an enrollment, with who paid it.
 *
 * @mixin Payment
 */
class OtherPaymentResource extends PaymentResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'student' => [...$this->student->only(['uuid', 'name']), 'student_number' => $this->student->student->student_number],
            'school' => $this->school->only(['uuid', 'name', 'code']),
        ];
    }
}
