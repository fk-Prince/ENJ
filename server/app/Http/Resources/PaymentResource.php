<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['uuid', 'description', 'method', 'reference', 'receipt_number', 'void_reason', 'voided_at']),
            'amount' => (float) $this->amount,
            'paid_on' => $this->paid_on->toDateString(),
            'received_by' => $this->receiver?->name,
            'voided_by' => $this->voider?->name,
        ];
    }
}
