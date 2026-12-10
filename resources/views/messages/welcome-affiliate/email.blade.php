@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    @if ($byAdmin)
        <p>An affiliate account has been created for you at {{ config('app.name') }}, and it's ready to use.</p>
    @else
        <p>Welcome to the {{ config('app.name') }} affiliate program! Your account is approved.</p>
    @endif
    <p>Open your affiliate panel, copy your link and share it. You earn a commission on every course bought through your link.</p>

    @include('messages.partials.button', ['url' => $panelUrl, 'label' => 'Open affiliate panel'])

    @if ($byAdmin)
        <p>Don't know your password? Use <a href="{{ $forgotUrl }}" style="color:#4f46e5;">Forgot password</a> on the login page to set your own.</p>
    @endif
@endsection

@section('footer')
    You're getting this email because {{ $byAdmin ? 'an affiliate account was created for you' : 'your affiliate account was approved' }} at {{ config('app.name') }}.
@endsection
