<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\PaymentFields;
use Illuminate\Foundation\Http\FormRequest;

/** Sales > Payments > Record payment: money an admin received for one or more dues of one order. */
class RecordPaymentRequest extends FormRequest
{
    use PaymentFields;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:order_list,id'],
            // Any of our accounts, one hidden from students too. The method and provider come from it.
            'payment_account_id' => ['required', 'integer', 'exists:payment_accounts,id'],
            // Always, cash included (the receipt number), so every recorded payment can be traced.
            'trx_id' => ['required', 'string', 'max:60'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
        ] + $this->paymentRules();
    }

    public function attributes(): array
    {
        return ['trx_id' => 'TrxID or receipt number', 'payment_account_id' => 'account', 'paid_at' => 'time paid'];
    }
}
