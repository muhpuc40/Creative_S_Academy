@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    @if ($paid)
        <p>Your payout of <strong>৳{{ $amount }}</strong> was sent.</p>
        <table style="margin:16px 0;font-size:14px;border-collapse:collapse;">
            <tr><td style="padding:4px 16px 4px 0;color:#6b7280;">Reference</td><td style="padding:4px 0;"><strong>{{ $trxId }}</strong></td></tr>
            @if ($sentTo)
                <tr><td style="padding:4px 16px 4px 0;color:#6b7280;">Sent to</td><td style="padding:4px 0;">{{ $sentTo }}</td></tr>
            @endif
        </table>
        @if ($note)
            <div style="margin:16px 0;padding:12px 16px;border-left:3px solid #8437e7;background:#f7f3fe;white-space:pre-line;">{{ $note }}</div>
        @endif
        <p style="font-size:13px;color:#6b7280;">If you can't find the money, reply on a support ticket with this reference.</p>
    @else
        <p>Your payout request of <strong>৳{{ $amount }}</strong> was not approved:</p>
        <div style="margin:16px 0;padding:12px 16px;border-left:3px solid #8437e7;background:#f7f3fe;white-space:pre-line;">{{ $reason }}</div>
        <p>The money is in your balance again; you can ask for it once the reason is sorted out.</p>
    @endif
    @include('messages.partials.button', ['url' => $url, 'label' => 'View payouts'])
@endsection
