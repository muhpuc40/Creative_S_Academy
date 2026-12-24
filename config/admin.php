<?php

return [

    'menu' => [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'home', 'match' => 'admin.dashboard'],

        ['heading' => 'Learning'],
        ['label' => 'Courses', 'route' => 'admin.courses.index', 'icon' => 'book', 'match' => 'admin.courses.*'],
        ['label' => 'Batches', 'route' => 'admin.batches.index', 'icon' => 'layers', 'match' => 'admin.batches.*'],
        ['label' => 'Certificates', 'route' => 'admin.certificates.index', 'icon' => 'award', 'match' => 'admin.certificates.*'],
        ['label' => 'Categories', 'route' => 'admin.categories.index', 'icon' => 'tag', 'match' => 'admin.categories.*'],
        ['label' => 'Content library', 'route' => 'admin.library.content.index', 'icon' => 'video', 'match' => 'admin.library.content.*'],
        ['label' => 'Resource library', 'route' => 'admin.library.resources.index', 'icon' => 'folder', 'match' => 'admin.library.resources.*'],

        ['heading' => 'People'],
        ['label' => 'Students', 'route' => 'admin.students.index', 'icon' => 'users', 'match' => 'admin.students.*'],
        ['label' => 'Instructors', 'route' => 'admin.instructors.index', 'icon' => 'user', 'match' => 'admin.instructors.*'],
        ['label' => 'Affiliates', 'route' => 'admin.affiliates.index', 'icon' => 'share', 'match' => 'admin.affiliates.*'],

        ['heading' => 'Sales'],
        ['label' => 'Orders', 'route' => 'admin.orders.index', 'icon' => 'credit-card', 'match' => 'admin.orders.*'],
        ['label' => 'Payments', 'route' => 'admin.payments.index', 'icon' => 'inbox', 'match' => 'admin.payments.*'],
        ['label' => 'Payouts', 'route' => 'admin.payout-requests.index', 'icon' => 'send', 'match' => 'admin.payout-requests.*'],
        ['label' => 'Vouchers', 'route' => 'admin.vouchers.index', 'icon' => 'gift', 'match' => 'admin.vouchers.*'],
        ['label' => 'Combo offers', 'route' => 'admin.combos.index', 'icon' => 'percent', 'match' => 'admin.combos.*'],
        ['label' => 'Accounts', 'route' => 'admin.payment-accounts.index', 'icon' => 'wallet', 'match' => 'admin.payment-accounts.*'],

        ['heading' => 'Website'],
        ['label' => 'Hero content', 'route' => 'admin.website.hero.index', 'icon' => 'image', 'match' => 'admin.website.hero.*'],
        ['label' => 'Hero settings', 'route' => 'admin.website.hero-settings.edit', 'icon' => 'sliders', 'match' => 'admin.website.hero-settings.*'],
        ['label' => 'Popups', 'route' => 'admin.website.popups.index', 'icon' => 'layers', 'match' => 'admin.website.popups.*'],

        ['heading' => 'Communication'],
        ['label' => 'Support', 'route' => 'admin.support.index', 'icon' => 'message', 'match' => 'admin.support.*'],
        ['label' => 'SMS composer', 'route' => 'admin.communication.sms.create', 'icon' => 'send', 'match' => 'admin.communication.sms.*'],
        ['label' => 'Email composer', 'route' => 'admin.communication.email.create', 'icon' => 'mail', 'match' => 'admin.communication.email.*'],
        ['label' => 'Web phone', 'route' => 'admin.communication.softphone.index', 'icon' => 'phone', 'match' => 'admin.communication.softphone.*'],

        ['heading' => 'Payout'],
        ['label' => 'Settings', 'route' => 'admin.payout-settings.edit', 'icon' => 'wallet', 'match' => 'admin.payout-settings.*'],

        ['heading' => 'Security'],
        ['label' => 'Device Limit', 'route' => 'admin.device-limits.index', 'icon' => 'sliders', 'match' => 'admin.device-limits.*'],
        ['label' => 'Login Info', 'route' => 'admin.login-infos.index', 'icon' => 'lock', 'match' => 'admin.login-infos.*'],

        ['heading' => 'System'],
        ['label' => 'SMS', 'route' => 'admin.sms-settings.edit', 'icon' => 'phone', 'match' => 'admin.sms-settings.*'],
        ['label' => 'Logs', 'route' => 'admin.logs.index', 'icon' => 'file', 'match' => 'admin.logs.*'],
        ['label' => 'Server', 'route' => 'admin.server.index', 'icon' => 'monitor', 'match' => 'admin.server.*'],
        ['label' => 'Settings', 'route' => 'admin.settings.index', 'icon' => 'sliders', 'match' => 'admin.settings.*'],
        ['label' => 'File types', 'route' => 'admin.file-types.index', 'icon' => 'file', 'match' => 'admin.file-types.*'],
        ['label' => 'Meta Pixel', 'route' => 'admin.meta-pixel.edit', 'icon' => 'activity', 'match' => 'admin.meta-pixel.*'],
        ['label' => 'Google Meet', 'route' => 'admin.google-meet.index', 'icon' => 'video', 'match' => 'admin.google-meet.*'],
        ['label' => 'Security Check', 'route' => 'admin.security-check.index', 'icon' => 'shield', 'match' => 'admin.security-check.*'],
    ],

];
