<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserStatus;
use App\Http\Requests\Api\CheckoutRequest;
use Illuminate\Validation\Rule;

/**
 * Sales > New order (and its bill): the student's own checkout fields (combo, courses with batch
 * and payment plan, voucher), plus which student it is for and the admin's note.
 */
class OrderRequest extends CheckoutRequest
{
    public function rules(): array
    {
        return [
            // an active student account: a suspended or deleted one can't be ordered for
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('status', UserStatus::Active->value)->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:500'],
        ] + parent::rules();
    }

    public function messages(): array
    {
        return ['student_id.required' => 'Pick the student.', 'student_id.exists' => 'Pick an active student.'];
    }
}
