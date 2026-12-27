<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Service\TermEnrollmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Money that a cashier received, whatever it is for. */
abstract class ReceivePaymentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['bail', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'required_if:method,e_wallet,bank_transfer,check', 'string', 'max:100'],
            'receipt_number' => ['required', 'string', 'max:50'],
            'paid_on' => ['bail', 'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.TermEnrollmentService::today()->toDateString()],
        ];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Enter what this payment is for.',
            'amount.required' => 'Enter the amount.', 'amount.gt' => 'Enter an amount above 0.', 'method.required' => 'Choose how it was paid.',
            'reference.required_if' => 'Enter the reference number of the payment.', 'receipt_number.required' => 'Enter the number of the official receipt.',
            'paid_on.required' => 'Choose the day of the payment.', 'paid_on.before_or_equal' => 'Choose today or an earlier day.',
        ];
    }
}
