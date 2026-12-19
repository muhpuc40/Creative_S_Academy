{{--
    Action tab: the same account cards as every user (Account status, Sign out; can they sign in?), then the
    affiliate PROGRAM card (can they earn?) beside Reset password.
--}}
@include('admin.people.partials.actions', [
    'user' => $affiliate,
    'routes' => 'admin.affiliates.account',
    'devices' => $devices,
    'besidePassword' => 'admin.people.affiliates.partials.program-card',
])
