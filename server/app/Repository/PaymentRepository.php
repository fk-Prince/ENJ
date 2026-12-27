<?php

namespace App\Repository;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @extends BaseRepository<Payment> */
class PaymentRepository extends BaseRepository
{
    protected function model(): string
    {
        return Payment::class;
    }

    /** A school uses each receipt number once, whatever the payment is for. */
    public function receive(User $by, array $data): Payment
    {
        try {
            // Its own transaction, so one around it can still go on or be undone.
            return DB::transaction(fn () => $this->create([...$data, 'received_by' => $by->id]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['receipt_number' => 'This receipt number is used already. Check the receipt.']);
        }
    }

    /** Lock it first, so two people can't do this at once. */
    public function void(User $by, Payment $payment, string $reason): Payment
    {
        abort_if($payment->voided_at !== null, 409, 'This payment is voided already.');

        return $this->update($payment, ['void_reason' => $reason, 'voided_by' => $by->id, 'voided_at' => now()]);
    }
}
