@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    @if ($free)
        <p>Your order <strong>{{ $orderNo }}</strong> is confirmed. There was nothing to pay.</p>
    @else
        <p>We received <strong>{{ $amount }}</strong> for your order <strong>{{ $orderNo }}</strong>. Thank you.</p>
    @endif
    <p>Your invoice <strong>{{ $invoiceNo }}</strong> is attached as a PDF.@if ($due > 0) Still due on this order: <strong>{{ $dueLabel }}</strong>.@endif</p>
    <p style="margin:20px 0;">
        <a href="{{ $url }}" style="display:inline-block;padding:10px 18px;border-radius:6px;background:#111827;color:#ffffff;text-decoration:none;font-weight:bold;">View invoice online</a>
    </p>
    <p style="font-size:13px;color:#6b7280;">You can also open, print or download it any time from Payments in your student dashboard.</p>
@endsection

@section('footer')
    This is your payment invoice from {{ $issuer }}. Keep it for your records.
@endsection
