{{--
    Action tab: the same account cards as every user (Account status, Sign out; can they sign in?), then the
    instructor's SIGN-UP decision card (can they teach?) beside Reset password.
--}}
@include('admin.people.partials.actions', [
    'user' => $instructor,
    'routes' => 'admin.instructors.account',
    'devices' => $devices,
    'besidePassword' => 'admin.people.instructors.partials.approval-card',
])
