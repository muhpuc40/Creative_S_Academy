@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    <p>Welcome to the {{ config('app.name') }} affiliate program! Your account is approved.</p>
    <p>Open your affiliate panel, copy your link and share it. You earn a commission on every course bought through your link.</p>

    @include('messages.partials.button', ['url' => $panelUrl, 'label' => 'Open affiliate panel'])
@endsection

@section('footer')
    You're getting this email because your affiliate account at {{ config('app.name') }} was approved.
@endsection
