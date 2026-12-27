<?php

namespace App\Http\Requests;

/** For something else than an enrollment, like a uniform. Which students someone may choose is in OtherPaymentService. */
class ReceiveOtherPaymentRequest extends ReceivePaymentRequest
{
    public function rules(): array
    {
        return ['student_uuid' => ['required', 'uuid'], ...parent::rules()];
    }
}
