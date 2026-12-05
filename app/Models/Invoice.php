<?php

namespace App\Models;

use App\Models\Concerns\HasMonthlyNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One invoice: a verified payment, or the BDT 0 invoice of what an order got for free.
 * Made by App\Services\Invoice\InvoiceService and never changed afterwards.
 *
 * `data` (what the invoice prints):
 *   student  {name, phone, email}
 *   order    {no, total, paid, due}             the order's totals right after this invoice
 *   lines    [{course, batch, item, amount}]    item: "Admission (1 of 3)", "Full payment", "Access renewal"
 *   payment  {method, provider, paid_to, sender, trx_id, paid_at, verified_at} | null (free)
 */
class Invoice extends Model
{
    use HasMonthlyNumber;   // createNumbered(): INV-2612-0001, INV-2612-0002, ...

    public const NUMBER_COLUMN = 'invoice_no';
    public const NUMBER_PREFIX = 'INV';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'data' => 'array',
            'issued_at' => 'datetime',
            'emailed_at' => 'datetime',
            'sms_sent_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_list_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_list_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** The public page: https://invoice.creative-s-academy.com/{token} (locally APP_URL/invoice/{token}). */
    public function url(): string
    {
        return route('invoice.show', $this->token);
    }

    /** The PDF of the public page. */
    public function downloadUrl(): string
    {
        return route('invoice.download', $this->token);
    }
}
