@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    @if ($byAdmin)
        <p>An instructor account has been created for you at {{ config('app.name') }}. Here's what comes next:</p>
    @else
        <p>Welcome to {{ config('app.name') }}! Your instructor account is approved. Here's what comes next:</p>
    @endif
    <ol style="margin:0 0 16px;padding-left:20px;">
        <li style="margin-bottom:8px;"><strong>Complete your profile.</strong> Add your photo and title. Students see them on your batches.</li>
        <li><strong>Get your batches.</strong> An admin assigns you to batches. They show up in your panel with their classes and students.</li>
    </ol>

    @include('messages.partials.button', ['url' => $settingsUrl, 'label' => 'Complete your profile'])

    @if ($byAdmin)
        <p>Don't know your password? Use <a href="{{ $forgotUrl }}" style="color:#4f46e5;">Forgot password</a> on the login page to set your own.</p>
    @endif
@endsection

@section('footer')
    You're getting this email because {{ $byAdmin ? 'an instructor account was created for you' : 'your instructor account was approved' }} at {{ config('app.name') }}.
@endsection
