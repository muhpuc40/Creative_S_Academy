<?php

namespace App\Jobs;

use App\Enums\MessageChannel;
use App\Models\Invoice;
use App\Services\Invoice\InvoiceService;
use App\Services\Messaging\MessageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one invoice to its student by one channel:
 *   email  the invoice PDF attached + the link
 *   sms    a short text with the link
 * One job per channel, so a failed SMS never sends the email twice (and the other way round).
 * Goes to the student's current email / phone (not the copy printed on the invoice).
 */
class SendInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public int $invoiceId, public string $channel) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(InvoiceService $invoices, MessageService $messages): void
    {
        $invoice = Invoice::with('student')->find($this->invoiceId);
        $student = $invoice?->student;
        if (!$student) {
            return;
        }

        $data = [
            'issuer' => config('invoice.issuer.name'),
            'name' => $student->name,
            'invoiceNo' => $invoice->invoice_no,
            'orderNo' => $invoice->data['order']['no'],
            'amount' => 'BDT '.number_format((float) $invoice->amount, 2),
            'free' => (float) $invoice->amount <= 0,
            'due' => (float) $invoice->data['order']['due'],
            'dueLabel' => 'BDT '.number_format((float) $invoice->data['order']['due'], 2),
            'url' => $invoice->url(),
        ];

        if ($this->channel === 'email' && filled($student->email)) {
            $pdf = $invoices->pdf($invoice);
            $body = view('messages.invoice.email', $data)->render();
            Mail::html($body, fn ($message) => $message
                ->to($student->email)
                ->subject("Invoice {$invoice->invoice_no} - {$data['issuer']}")
                ->attachData($pdf, $invoice->invoice_no.'.pdf', ['mime' => 'application/pdf']));
            $invoice->update(['emailed_at' => now()]);
        } elseif ($this->channel === 'sms' && filled($student->phone)) {
            $messages->send(MessageChannel::Sms, $student->phone, 'invoice', $data);
            $invoice->update(['sms_sent_at' => now()]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('app_file')->error('Invoice not sent', [
            'invoice_id' => $this->invoiceId,
            'channel' => $this->channel,
            'error' => $exception->getMessage(),
        ]);
    }
}
