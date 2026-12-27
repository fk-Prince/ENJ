<?php

namespace App\Http\Requests;

use App\Enums\PricePlan;
use App\Guard\PaymentGuard;
use Illuminate\Validation\Rule;

class ReceiveEnrollmentPaymentRequest extends ReceivePaymentRequest
{
    public function authorize(): bool
    {
        PaymentGuard::requireHandle($this->user(), $this->route('enrollment'));

        return true;
    }

    public function rules(): array
    {
        // How the tuition is paid can be chosen with a payment. Not needed for only the enrollment fee.
        return [...parent::rules(), 'price_plan' => ['nullable', Rule::enum(PricePlan::class)]];
    }
}
