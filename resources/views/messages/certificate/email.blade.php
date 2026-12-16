@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    <p>Congratulations on completing <strong>{{ $course }}</strong>!</p>
    <p>Your certificate <strong>{{ $certificateNo }}</strong> is attached as a PDF. Its page lets you download it again, share it, or add it to your LinkedIn profile.</p>
    @include('messages.partials.button', ['url' => $url, 'label' => 'View certificate'])
    <p style="font-size:13px;color:#6b7280;">Anyone can check that it is genuine by scanning its QR code.</p>
@endsection

@section('footer')
    This certificate was issued by {{ $issuer }}. Keep this email for your records.
@endsection
