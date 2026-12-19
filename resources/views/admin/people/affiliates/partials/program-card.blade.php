{{-- Action tab: the affiliate PROGRAM status (can they earn?), shown beside Reset password. --}}
@php
    $programStatus = $profile->status;
    $programText = match ($programStatus) {
        \App\Enums\AffiliateStatus::Pending => 'This sign-up is waiting for your decision.',
        \App\Enums\AffiliateStatus::Approved => 'Approved: their referral link works and they earn commission.',
        \App\Enums\AffiliateStatus::Suspended => 'The program is suspended: their link stops working and they earn nothing new. They can still sign in.',
        \App\Enums\AffiliateStatus::Rejected => 'This sign-up was rejected.',
        default => 'No affiliate program record.',
    };
@endphp
<x-admin.card title="Affiliate program">
    <p class="text-sm text-slate-600">{{ $programText }}</p>
    <div class="mt-4 flex flex-wrap gap-2">
        @if ($programStatus === \App\Enums\AffiliateStatus::Pending)
            <form method="POST" action="{{ route('admin.affiliates.approve', $affiliate) }}" onsubmit="return confirm('Approve this affiliate?')">
                @csrf @method('PATCH')
                <x-admin.button type="submit"><x-admin.icon name="check" class="size-4" /> Approve</x-admin.button>
            </form>
            <form method="POST" action="{{ route('admin.affiliates.reject', $affiliate) }}" onsubmit="return confirm('Reject this affiliate?')">
                @csrf @method('PATCH')
                <x-admin.button type="submit" variant="danger"><x-admin.icon name="x-circle" class="size-4" /> Reject</x-admin.button>
            </form>
        @elseif ($programStatus === \App\Enums\AffiliateStatus::Approved)
            <form method="POST" action="{{ route('admin.affiliates.suspend', $affiliate) }}" onsubmit="return confirm('Suspend this affiliate\'s program? Their link stops working.')">
                @csrf @method('PATCH')
                <x-admin.button type="submit" variant="danger"><x-admin.icon name="shield" class="size-4" /> Suspend program</x-admin.button>
            </form>
        @elseif ($programStatus === \App\Enums\AffiliateStatus::Suspended)
            <form method="POST" action="{{ route('admin.affiliates.reactivate', $affiliate) }}" onsubmit="return confirm('Reactivate this affiliate\'s program?')">
                @csrf @method('PATCH')
                <x-admin.button type="submit"><x-admin.icon name="check-circle" class="size-4" /> Reactivate program</x-admin.button>
            </form>
        @endif
    </div>
</x-admin.card>
