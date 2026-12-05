{{--
    The invoice itself, shared by the web page (invoices/show) and the PDF (invoices/pdf).
    Plain tables + simple CSS only: the PDF engine (dompdf) knows no flexbox or grid.
    Data: App\Services\Invoice\InvoiceService::viewData().
--}}
@php
    use App\Support\Mask;
    use Illuminate\Support\Carbon;

    $money = fn ($amount) => 'BDT '.number_format((float) $amount, 2);
    $date = fn (?string $iso) => $iso ? Carbon::parse($iso)->timezone(config('app.timezone'))->format('j M Y') : '-';
    $methods = ['mfs' => 'Mobile banking', 'cash' => 'Cash', 'bank' => 'Bank transfer'];
    $payment = $d['payment'];
@endphp

<table class="w-full">
    <tr>
        <td class="top">
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ $issuer['name'] }}" class="logo">
            @else
                <div class="issuer-name">{{ $issuer['name'] }}</div>
            @endif
            <div class="muted small issuer">
                {!! collect($issuer['phones'])->map(fn ($phone) => e($phone))->implode(' &nbsp;|&nbsp; ') !!}<br>
                {{ $issuer['email'] }}<br>
                {{ $issuer['website'] }}
            </div>
        </td>
        <td class="top right">
            <div class="title">INVOICE</div>
            <table class="meta">
                <tr><td class="muted">Invoice no.</td><td class="strong">{{ $invoice->invoice_no }}</td></tr>
                <tr><td class="muted">Date</td><td>{{ $invoice->issued_at->timezone(config('app.timezone'))->format('j M Y') }}</td></tr>
                <tr><td class="muted">Order no.</td><td>{{ $d['order']['no'] }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<div class="rule"></div>

<table class="w-full">
    <tr>
        <td class="top half">
            <div class="label">Billed to</div>
            <div class="strong">{{ $d['student']['name'] }}</div>
            <div class="muted">{{ Mask::phone((string) $d['student']['phone']) }}</div>
            <div class="muted">{{ Mask::email((string) $d['student']['email']) }}</div>
        </td>
        <td class="top half right">
            <div class="label">Amount received</div>
            <div class="amount">{{ $money($invoice->amount) }}</div>
            <div class="stamp">PAID</div>
        </td>
    </tr>
</table>

<table class="w-full items">
    <thead>
        <tr>
            <th class="num">#</th>
            <th>Description</th>
            <th class="right">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($d['lines'] as $i => $line)
            <tr>
                <td class="num muted">{{ $i + 1 }}</td>
                <td>
                    <div class="strong">{{ $line['course'] }}</div>
                    <div class="muted small">{{ implode(' · ', array_filter([$line['batch'], $line['item']])) }}</div>
                </td>
                <td class="right">{{ $money($line['amount']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="w-full">
    <tr>
        <td class="top half">
            <div class="label">Payment details</div>
            @if ($payment)
                <table class="details">
                    <tr><td class="muted">Method</td><td>{{ $payment['provider'] ?: ($methods[$payment['method']] ?? ucfirst($payment['method'])) }}{{ $payment['provider'] ? ' ('.($methods[$payment['method']] ?? $payment['method']).')' : '' }}</td></tr>
                    @if ($payment['paid_to'])<tr><td class="muted">Paid to</td><td>{{ $payment['paid_to'] }}</td></tr>@endif
                    @if ($payment['sender'])<tr><td class="muted">Paid from</td><td>{{ Mask::phone((string) $payment['sender']) }}</td></tr>@endif
                    @if ($payment['trx_id'])<tr><td class="muted">Transaction ID</td><td>{{ $payment['trx_id'] }}</td></tr>@endif
                    <tr><td class="muted">Payment date</td><td>{{ $date($payment['paid_at'] ?? $payment['verified_at']) }}</td></tr>
                    <tr><td class="muted">Verified on</td><td>{{ $date($payment['verified_at']) }}</td></tr>
                </table>
            @else
                <div class="muted small">No payment was needed: free or fully discounted.</div>
            @endif
        </td>
        <td class="top half">
            <table class="totals">
                <tr class="grand"><td>Total paid</td><td class="right">{{ $money($invoice->amount) }}</td></tr>
                <tr><td class="muted">Order total</td><td class="right">{{ $money($d['order']['total']) }}</td></tr>
                <tr><td class="muted">Paid to date</td><td class="right">{{ $money($d['order']['paid']) }}</td></tr>
                <tr><td class="strong">Balance due</td><td class="right strong">{{ $money($d['order']['due']) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table class="w-full footer">
    <tr>
        <td class="bottom qr-cell">
            <img src="{{ $qr }}" alt="QR code" class="qr">
        </td>
        <td class="bottom qr-text">
            <div class="strong small">Scan to verify</div>
            <div class="muted small">Opens this invoice on our website,<br>so you can check it is genuine.</div>
        </td>
        <td class="bottom seal-cell">
            @if ($seal)<img src="{{ $seal }}" alt="Seal" class="seal">@endif
        </td>
        <td class="bottom sign-cell">
            <div class="sign-image">@if ($signature)<img src="{{ $signature }}" alt="Signature" class="signature">@endif</div>
            <div class="sign-line">Authorized signature</div>
        </td>
    </tr>
</table>

<div class="note">This is a system-generated invoice. Thank you for learning with {{ $issuer['name'] }}.</div>
