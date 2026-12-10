<?php

namespace App\Http\Requests\Admin\People;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** People > Affiliates > Add affiliate. An empty ref code is made from the name (e.g. RAHIM482). */
class AffiliateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->email)),
            'phone' => preg_replace('/\s+/', '', (string) $this->phone),
            'ref_code' => strtoupper(trim((string) $this->ref_code)) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('affiliates', 'email')],
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/', Rule::unique('affiliates', 'phone')],
            'ref_code' => ['nullable', 'regex:/^[A-Z0-9]{4,20}$/', Rule::unique('affiliate_profiles', 'ref_code')],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter an 11-digit mobile number, e.g. 01712345678.',
            'ref_code.regex' => 'Use 4 to 20 letters and numbers, no spaces.',
            'ref_code.unique' => 'Another affiliate already uses this code.',
        ];
    }
}
