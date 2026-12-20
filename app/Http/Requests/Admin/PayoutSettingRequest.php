<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Payout > Settings: both rows in one form (affiliate[...], instructor[...]), so their shares are checked together. */
class PayoutSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['affiliate', 'instructor'] as $type) {
            $row = (array) $this->input($type, []);
            $row['is_active'] = $this->boolean("{$type}.is_active");
            $row['auto_approve'] = $this->boolean("{$type}.auto_approve");
            $row['payout_methods'] = array_values((array) ($row['payout_methods'] ?? []));
            $this->merge([$type => $row]);
        }
    }

    public function rules(): array
    {
        $rules = [];
        foreach (['affiliate', 'instructor'] as $type) {
            $rules += [
                "{$type}.is_active" => ['boolean'],
                "{$type}.auto_approve" => ['boolean'],
                "{$type}.commission_percent" => ['required', 'numeric', 'min:0', 'max:100'],
                "{$type}.hold_days" => ['required', 'integer', 'min:0', 'max:365'],
                "{$type}.min_payout_amount" => ['required', 'integer', 'min:100', 'max:999900', 'multiple_of:100'],   // payouts are round figures
                "{$type}.payout_day" => ['required', 'integer', 'min:1', 'max:28'],
                "{$type}.payout_methods" => ['required', 'array', 'min:1'],
                "{$type}.payout_methods.*" => ['distinct', Rule::enum(PaymentMethod::class)],
            ];
        }
        return $rules;
    }

    public function messages(): array
    {
        return [
            '*.payout_day.max' => 'Pick a day from 1 to 28, so it exists in every month.',
            '*.min_payout_amount.multiple_of' => 'The minimum payout must be a multiple of 100 (e.g. 500, 1000).',
            '*.min_payout_amount.integer' => 'The minimum payout must be a multiple of 100 (e.g. 500, 1000).',
            '*.payout_methods.required' => 'Choose at least one way to pay.',
            '*.payout_methods.min' => 'Choose at least one way to pay.',
        ];
    }

    public function attributes(): array
    {
        $names = [];
        foreach (['affiliate' => 'affiliate', 'instructor' => 'instructor'] as $type => $who) {
            $names += [
                "{$type}.commission_percent" => "{$who} commission",
                "{$type}.hold_days" => 'hold days',
                "{$type}.min_payout_amount" => 'minimum payout',
                "{$type}.payout_day" => 'payout day',
            ];
        }

        return $names;
    }

    /** The admin keeps the rest, so the two shares can't add up to more than 100%. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $total = (float) $this->input('affiliate.commission_percent') + (float) $this->input('instructor.commission_percent');
            if ($total > 100) {
                $v->errors()->add('instructor.commission_percent', 'Affiliate and instructor together can\'t be more than 100%.');
            }
        });
    }
}
