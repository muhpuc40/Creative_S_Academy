<?php

namespace App\Http\Controllers\Admin\Sales;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Invoice\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin actions on an invoice. Viewing / downloading uses the invoice's public link. */
class InvoiceController extends Controller
{
    /** POST /invoices/{invoice}/resend - channel: email | sms | both */
    public function resend(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $channel = $request->validate(['channel' => ['required', 'in:email,sms,both']])['channel'];
        $invoices->send($invoice, $channel === 'both' ? InvoiceService::CHANNELS : [$channel]);

        $by = ['email' => 'email', 'sms' => 'SMS', 'both' => 'email and SMS'][$channel];

        return back()->with('success', "Invoice {$invoice->invoice_no} is being sent again by {$by}.");
    }
}
