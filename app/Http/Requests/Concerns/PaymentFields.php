<?php

namespace App\Http\Requests\Concerns;

/**
 * What a student's payment proof (Api\PaymentSubmitRequest) and an admin's recorded payment
 * (Admin\RecordPaymentRequest) have in common: which dues it pays, how much, and the details.
 * Each request adds what differs (the account, the TrxID, when it was paid).
 */
trait PaymentFields
{
    protected function paymentRules(): array
    {
        return [
            // Which dues this one payment covers - can span several courses in the same order.
            // Ownership and status (must all be unpaid) are checked in PaymentService, not here.
            'installment_ids' => ['required', 'array', 'min:1', 'max:50'],
            'installment_ids.*' => ['required', 'integer', 'distinct', 'exists:order_item_installments,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'sender_account' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
