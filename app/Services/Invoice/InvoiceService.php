<?php

namespace App\Services\Invoice;

use App\Enums\InstallmentStatus;
use App\Jobs\SendInvoice;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItemInstallment;
use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Makes invoices and draws them (web page + PDF from the same template).
 *
 *   forPayment()   PaymentService::verify(), inside its transaction: one invoice per verified payment.
 *   forFreeDues()  checkout / renewal: one BDT 0 invoice for what the order got for free.
 *   send()         emails (PDF attached) and texts (link) it to the student, in the background.
 *
 * Both are safe to call twice: an invoice that exists is returned as it is. An invoice is a copy
 * taken at that moment (Invoice::$data) and is never changed afterwards. A new invoice is sent
 * automatically once the transaction that made it is saved.
 */
class InvoiceService
{
    public function forPayment(Payment $payment): Invoice
    {
        if ($existing = Invoice::where('payment_list_id', $payment->id)->first()) {
            return $existing;
        }

        $payment->loadMissing(['order', 'student', 'account']);
        $dues = OrderItemInstallment::with(['item.course', 'item.batch', 'item.installments'])
            ->where('payment_id', $payment->id)
            ->orderBy('order_item_id')->orderBy('sequence')
            ->get();

        $account = $payment->account;

        return $this->make($payment->order, $dues, (float) $payment->amount, $payment, [
            'method' => $payment->method->value,
            'provider' => $payment->provider,
            'paid_to' => $account ? trim(implode(' ', array_filter([$account->provider, $account->account_no]))) : null,
            'sender' => $payment->sender_account,
            'trx_id' => $payment->trx_id,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'verified_at' => ($payment->verified_at ?? now())->toIso8601String(),
        ]);
    }

    /** The BDT 0 invoice of an order's free dues (born paid, no payment). Null when it has none. */
    public function forFreeDues(Order $order): ?Invoice
    {
        if ($existing = Invoice::where('order_list_id', $order->id)->whereNull('payment_list_id')->first()) {
            return $existing;
        }

        $dues = OrderItemInstallment::with(['item.course', 'item.batch', 'item.installments'])
            ->whereHas('item', fn ($q) => $q->where('order_list_id', $order->id))
            ->where('status', InstallmentStatus::Paid)
            ->whereNull('payment_id')
            ->orderBy('order_item_id')->orderBy('sequence')
            ->get();

        return $dues->isEmpty() ? null : $this->make($order, $dues, 0.0, null, null);
    }

    public const CHANNELS = ['email', 'sms'];

    /**
     * Email (with the PDF) and/or SMS (with the link) to the student. Queued; runs after the
     * current transaction commits. @param list<string> $channels some of CHANNELS
     */
    public function send(Invoice $invoice, array $channels = self::CHANNELS): void
    {
        foreach (array_intersect(self::CHANNELS, $channels) as $channel) {
            SendInvoice::dispatch($invoice->id, $channel)->afterCommit();
        }
    }

    /** Everything resources/views/invoices/* needs. $forPdf: for the PDF engine (see logo()). */
    public function viewData(Invoice $invoice, bool $forPdf = false): array
    {
        return [
            'invoice' => $invoice,
            'd' => $invoice->data,
            'issuer' => config('invoice.issuer'),
            'logo' => $this->logo($forPdf),
            'seal' => $this->image(config('invoice.seal')),
            'signature' => $this->image(config('invoice.signature')),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(
                (string) QrCode::format('svg')->size(220)->margin(0)->errorCorrection('M')->generate($invoice->url())
            ),
        ];
    }

    /** The invoice as a PDF file (bytes). */
    public function pdf(Invoice $invoice): string
    {
        return Pdf::loadView('invoices.pdf', $this->viewData($invoice, forPdf: true))->setPaper('a4')->output();
    }

    /** @param Collection<int, OrderItemInstallment> $dues */
    private function make(Order $order, Collection $dues, float $amount, ?Payment $payment, ?array $paymentData): Invoice
    {
        $order->refresh()->loadMissing('student');   // the totals right after this payment

        $invoice = Invoice::createNumbered([
            'token' => $this->newToken(),
            'order_list_id' => $order->id,
            'payment_list_id' => $payment?->id,
            'student_id' => $order->student_id,
            'amount' => $amount,
            'issued_at' => now(),
            'data' => [
                'student' => [
                    'name' => $order->student->name,
                    'phone' => $order->student->phone,
                    'email' => $order->student->email,
                ],
                'order' => [
                    'no' => $order->order_no,
                    'total' => (float) $order->total,
                    'paid' => (float) $order->paid_amount,
                    'due' => max(0.0, $order->dueAmount()),
                ],
                'lines' => $dues->map(fn (OrderItemInstallment $due) => [
                    'course' => $due->item->course?->title ?? 'Course',
                    'batch' => $due->item->batch?->name,
                    'item' => $this->describe($due),
                    'amount' => (float) $due->amount,
                ])->values()->all(),
                'payment' => $paymentData,
            ],
        ]);

        $this->send($invoice);

        return $invoice;
    }

    /** "Admission (1 of 3)", "Full payment", "Access renewal". */
    private function describe(OrderItemInstallment $due): string
    {
        if ($due->item->isRenewal()) {
            return 'Access renewal';
        }

        $count = $due->item->installments->count();

        return $count > 1 ? "{$due->title} ({$due->sequence} of {$count})" : $due->title;
    }

    /** 20 random lowercase letters/digits: the key of the public link (not guessable). */
    private function newToken(): string
    {
        do {
            $token = Str::lower(Str::random(20));
        } while (Invoice::where('token', $token)->exists());

        return $token;
    }

    /**
     * The logo SVG as it is. For the PDF its colour gradients become one solid colour each (the
     * middle of the gradient): the PDF engine can't draw SVG gradients and would paint them black.
     */
    private function logo(bool $forPdf): ?string
    {
        $path = config('invoice.logo');
        if (!is_file($path)) {
            return null;
        }
        $svg = (string) file_get_contents($path);

        return 'data:image/svg+xml;base64,'.base64_encode($forPdf ? $this->solidGradients($svg) : $svg);
    }

    /** fill="url(#gradient)" -> the gradient's middle colour (follows xlink:href="#other-gradient"). */
    private function solidGradients(string $svg): string
    {
        preg_match_all('/<(?:linear|radial)Gradient\b([^>]*?)(?:\/>|>(.*?)<\/(?:linear|radial)Gradient>)/s', $svg, $gradients, PREG_SET_ORDER);

        $colors = [];
        $links = [];
        foreach ($gradients as $g) {
            if (!preg_match('/\bid="([^"]+)"/', $g[1], $id)) {
                continue;
            }
            preg_match_all('/stop-color="#([0-9a-fA-F]{6})"/', $g[2] ?? '', $stops);
            if ($stops[1]) {
                [$a, $b] = [hexdec(reset($stops[1])), hexdec(end($stops[1]))];
                $mix = fn (int $shift) => intdiv((($a >> $shift) & 255) + (($b >> $shift) & 255), 2);
                $colors[$id[1]] = sprintf('#%02x%02x%02x', $mix(16), $mix(8), $mix(0));
            } elseif (preg_match('/href="#([^"]+)"/', $g[1], $link)) {
                $links[$id[1]] = $link[1];
            }
        }
        foreach ($links as $id => $target) {
            $colors[$id] ??= $colors[$target] ?? null;
        }

        return (string) preg_replace_callback('/url\(#([^)]+)\)/', fn ($m) => $colors[$m[1]] ?? '#000000', $svg);
    }

    /** A file from public/ as a data URI (the PDF needs no web access then), or null if it's missing. */
    private function image(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        $mime = str_ends_with(strtolower($path), '.svg') ? 'image/svg+xml' : (mime_content_type($path) ?: 'image/png');

        return "data:{$mime};base64,".base64_encode((string) file_get_contents($path));
    }
}
