@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    @if ($byAdmin)
        <p>An account has been created for you at {{ config('app.name') }}.</p>
    @else
        <p>Welcome to {{ config('app.name') }}! Your student account is ready.</p>
    @endif
    <p>Browse our courses and enroll in the one that fits you. Your classes, recordings and results will all be in your dashboard.</p>

    @include('messages.partials.button', ['url' => $coursesUrl, 'label' => 'Browse courses'])

    <p>Log in with <strong>{{ $email }}</strong>@if ($phone) or <strong>{{ $phone }}</strong>@endif.</p>
    @if ($byAdmin)
        <p>Don't know your password? Use <a href="{{ $forgotUrl }}" style="color:#4f46e5;">Forgot password</a> on the login page to set your own.</p>
    @endif
@endsection

@section('footer')
    You're getting this email because {{ $byAdmin ? 'an account was created for you' : 'you signed up' }} at {{ config('app.name') }}.
@endsection
