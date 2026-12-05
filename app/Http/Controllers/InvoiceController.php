<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Invoice\InvoiceService;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The public invoice page (https://invoice.creative-s-academy.com/{token}) and its PDF.
 * No login: the random token is the key. The page is also how an invoice is verified: its QR code
 * opens it, so a printed or edited copy can be checked against what was really issued.
 */
class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoices) {}

    public function show(string $token): Response
    {
        $view = view('invoices.show', $this->invoices->viewData($this->find($token)));

        return $this->private(response($view));
    }

    public function download(string $token): Response
    {
        $invoice = $this->find($token);

        return $this->private(response($this->invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->invoice_no.'.pdf"',
        ]));
    }

    private function find(string $token): Invoice
    {
        return Invoice::where('token', $token)->firstOrFail();
    }

    /** Not for search engines, not for shared caches. */
    private function private(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
