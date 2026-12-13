<?php

namespace App\Support;

use App\Models\PaymentVoucher;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * A student as the admin's student search shows them (x-admin.student-search and its search
 * route): who they are, and the vouchers they can still use (offered on Sales > New order).
 */
class StudentPicker
{
    /**
     * @param  Collection<int, Student>  $students
     * @return list<array{id: int, public_id: string, name: string, email: string, phone: ?string, roll: ?string, vouchers: list<array{code: string, title: ?string, label: string}>}>
     */
    public static function rows(Collection $students): array
    {
        $vouchers = PaymentVoucher::active()->whereIn('student_id', $students->pluck('id'))->orderBy('expires_at')
            ->get(['student_id', 'code', 'title', 'amount_type', 'amount'])
            ->groupBy('student_id');

        return $students->map(fn (Student $student) => [
            'id' => $student->id,
            'public_id' => $student->public_id,
            'name' => $student->name,
            'email' => $student->email,
            'phone' => $student->phone,
            'roll' => $student->roll,
            'vouchers' => ($vouchers[$student->id] ?? collect())
                ->map(fn (PaymentVoucher $voucher) => ['code' => $voucher->code, 'title' => $voucher->title, 'label' => $voucher->amountLabel()])
                ->values()->all(),
        ])->values()->all();
    }
}
