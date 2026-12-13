<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentMethod;
use App\Http\Requests\Concerns\PaymentFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/student/payments - details (TrxID etc.) of money sent for one or more dues of one order. */
class PaymentSubmitRequest extends FormRequest
{
    use PaymentFields;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            // Only an account currently shown to students (Sales > Accounts).
            'payment_account_id' => ['nullable', 'integer', Rule::exists('payment_accounts', 'id')->where('is_active', true)],
            'provider' => ['nullable', 'string', 'max:60'],
            // A reference the student types in: bKash/Nagad TrxID, or a bank reference number.
            'trx_id' => ['required_unless:method,cash', 'nullable', 'string', 'max:60'],
            'paid_at' => ['nullable', 'date'],
        ] + $this->paymentRules();
    }
}
