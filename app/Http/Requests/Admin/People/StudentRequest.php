<?php

namespace App\Http\Requests\Admin\People;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Add a student (POST, password required) or edit one (PUT, no password here: see the Action tab). */
class StudentRequest extends FormRequest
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
            'roll' => trim((string) $this->roll) ?: null,
        ]);
    }

    public function rules(): array
    {
        $id = $this->route('student')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('students', 'email')->ignore($id)],
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/', Rule::unique('students', 'phone')->ignore($id)],
            'roll' => ['nullable', 'string', 'max:30', Rule::unique('students', 'roll')->ignore($id)],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:male,female,other'],
            'address' => ['nullable', 'string', 'max:255'],
            'verified' => ['nullable', 'boolean'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
            'password' => $this->isMethod('post')
                ? ['required', 'confirmed', Password::min(8)->letters()->numbers()]
                : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter an 11-digit mobile number, e.g. 01712345678.'];
    }
}
