{{-- Action tab: the instructor's sign-up decision (can they teach?), shown beside Reset password. --}}
@php
    $approval = $instructor->approval_status;
    $decided = $instructor->approved_at
        ? ' on '.$instructor->approved_at->format('d M Y').($instructor->approvedBy ? ' by '.$instructor->approvedBy->name : '')
        : '';
    $approvalText = match ($approval) {
        \App\Enums\ApprovalStatus::Pending => 'This sign-up is waiting for your decision.',
        \App\Enums\ApprovalStatus::Approved => 'Approved'.$decided.': they can be assigned to batches and teach.',
        \App\Enums\ApprovalStatus::Rejected => 'This sign-up was rejected'.$decided.'.',
    };
@endphp
<x-admin.card title="Instructor sign-up">
    <p class="text-sm text-slate-600">{{ $approvalText }}</p>
    @if ($approval === \App\Enums\ApprovalStatus::Pending)
        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.instructors.approve', $instructor) }}" onsubmit="return confirm('Approve this instructor? They get a welcome email.')">
                @csrf @method('PATCH')
                <x-admin.button type="submit"><x-admin.icon name="check" class="size-4" /> Approve</x-admin.button>
            </form>
            <form method="POST" action="{{ route('admin.instructors.reject', $instructor) }}" onsubmit="return confirm('Reject this instructor?')">
                @csrf @method('PATCH')
                <x-admin.button type="submit" variant="danger"><x-admin.icon name="x-circle" class="size-4" /> Reject</x-admin.button>
            </form>
        </div>
    @endif
</x-admin.card>
