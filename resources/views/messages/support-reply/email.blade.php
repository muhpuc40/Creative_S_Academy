@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    <p>We replied to your support ticket <strong>{{ $ticketNo }}</strong>: {{ $subject }}</p>
    <div style="margin:16px 0;padding:12px 16px;border-left:3px solid #8437e7;background:#f7f3fe;white-space:pre-line;">{{ $reply }}</div>
    @if ($files > 0)
        <p style="font-size:13px;color:#6b7280;">{{ $files === 1 ? 'A file is' : "{$files} files are" }} attached to the reply. Open the ticket to see {{ $files === 1 ? 'it' : 'them' }}.</p>
    @endif
    @include('messages.partials.button', ['url' => $url, 'label' => 'View ticket'])
    <p style="font-size:13px;color:#6b7280;">To answer, reply on the ticket page; replies to this email are not read.</p>
@endsection
