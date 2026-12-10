@extends('messages.layouts.email')

@section('content')
    <p>Hello {{ $name }},</p>
    <p>Welcome to {{ config('app.name') }}! Your instructor account is approved. Here's what comes next:</p>
    <ol style="margin:0 0 16px;padding-left:20px;">
        <li style="margin-bottom:8px;"><strong>Complete your profile.</strong> Add your photo and title. Students see them on your batches.</li>
        <li><strong>Get your batches.</strong> An admin assigns you to batches. They show up in your panel with their classes and students.</li>
    </ol>

    @include('messages.partials.button', ['url' => $settingsUrl, 'label' => 'Complete your profile'])
@endsection

@section('footer')
    You're getting this email because your instructor account at {{ config('app.name') }} was approved.
@endsection
