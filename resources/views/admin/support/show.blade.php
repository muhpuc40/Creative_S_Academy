{{-- One support ticket: the conversation, reply (with files), close. See Admin\Communication\SupportTicketController. --}}
@php
    use App\Http\Controllers\Admin\Communication\SupportTicketController;
    use App\Services\Support\SupportService;
    $user = $ticket->user;
    $who = SupportTicketController::WHO[$ticket->user_type] ?? $ticket->user_type;
    $statusColor = ['open' => 'amber', 'answered' => 'green', 'closed' => 'gray'][$ticket->status->value];
    $initials = collect(preg_split('/\s+/', trim((string) $user?->name)))->filter()->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join('') ?: '?';
    // a student has a page; affiliates and instructors open in their list, searched by email
    $profileUrl = match (true) {
        ! $user => null,
        $ticket->user_type === 'student' => route('admin.students.show', $user),
        $ticket->user_type === 'affiliate' => route('admin.affiliates.index', ['q' => $user->email]),
        default => route('admin.instructors.index', ['q' => $user->email]),
    };
    $size = fn (int $bytes) => $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB';
@endphp
<x-admin.layout :title="$ticket->ticket_no">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
        <div class="contents min-w-0 sm:block">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                <h1 class="font-mono text-2xl font-semibold text-slate-900">{{ $ticket->ticket_no }}</h1>
                <x-admin.badge :color="$statusColor">{{ $ticket->status->label() }}</x-admin.badge>
            </div>
            <p class="order-last mt-1 min-w-0 basis-full break-words text-sm text-slate-500">{{ $ticket->subject }}</p>
        </div>
        <x-admin.back-button :fallback="route('admin.support.index')" class="shrink-0" />
    </div>

    @if ($errors->any())
        <x-admin.alert type="error" class="mb-6">{{ $errors->first() }}</x-admin.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="Conversation">
                <div class="space-y-4">
                    @foreach ($ticket->messages as $message)
                        @php $mine = $message->byAdmin(); @endphp
                        <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[85%] rounded-2xl px-4 max-sm:max-w-[92%] py-3 {{ $mine ? 'rounded-br-sm bg-indigo-50 ring-1 ring-indigo-100' : 'rounded-bl-sm bg-slate-50 ring-1 ring-slate-200' }}">
                                <p class="text-xs text-slate-500">
                                    <span class="font-medium text-slate-700">{{ $mine ? ($message->admin?->name ?? 'Removed admin') : ($user?->name ?? $who) }}</span>
                                    · {{ $message->created_at->format('d M Y, h:i A') }}
                                </p>
                                <p class="mt-1 whitespace-pre-line break-words text-sm text-slate-800">{{ $message->message }}</p>

                                @if ($message->attachments->isNotEmpty())
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        @foreach ($message->attachments as $file)
                                            @php $url = route('admin.support.attachment', $file); @endphp
                                            @if ($file->isImage())
                                                <a href="{{ $url }}" target="_blank" rel="noopener" title="{{ $file->original_name }}"
                                                    class="block overflow-hidden rounded-lg ring-1 ring-slate-200 hover:ring-indigo-400">
                                                    <img src="{{ $url }}" alt="{{ $file->original_name }}" class="h-24 w-32 object-cover" loading="lazy">
                                                </a>
                                            @else
                                                <a href="{{ $url }}" class="flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-xs max-sm:max-w-full ring-1 ring-slate-200 hover:ring-indigo-400">
                                                    <x-admin.icon name="file" class="size-4 shrink-0 text-red-500" />
                                                    <span class="max-w-[12rem] truncate font-medium text-slate-700">{{ $file->original_name }}</span>
                                                    <span class="shrink-0 text-slate-400">{{ $size($file->size) }}</span>
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-admin.card>

            @if ($ticket->isClosed())
                <div class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600 ring-1 ring-inset ring-slate-200">
                    Closed on {{ $ticket->closed_at->format('d M Y, h:i A') }}
                    by {{ $ticket->closed_by ? ($ticket->closedBy?->name ?? 'a removed admin') : ($user?->name ?? 'the '.strtolower($who)) }}.
                    No more replies can be added.
                </div>
            @else
                <x-admin.card title="Reply">
                    <form method="POST" action="{{ route('admin.support.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-3"
                        x-data="{ files: [] }">
                        @csrf
                        <textarea name="message" rows="4" required maxlength="{{ SupportService::MAX_MESSAGE }}"
                            class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600"
                            placeholder="Write your reply...">{{ old('message') }}</textarea>

                        <div>
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white px-3 py-1.5 text-sm font-medium text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50">
                                <x-admin.icon name="upload" class="size-4" /> Attach files
                                <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="sr-only"
                                    @change="files = [...$event.target.files].map(f => f.name)">
                            </label>
                            <span class="ml-2 text-xs text-slate-500 max-sm:mt-2 max-sm:ml-0 max-sm:block max-sm:break-words" x-text="files.length ? files.join(', ') : 'Up to {{ SupportService::MAX_FILES }} files: JPG, PNG, WEBP or PDF, 5 MB each'"></span>
                        </div>

                        <div class="flex justify-end">
                            <x-admin.button type="submit"><x-admin.icon name="send" class="size-4" /> Send reply</x-admin.button>
                        </div>
                    </form>
                </x-admin.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-admin.card :title="$who">
                <div class="flex items-center gap-4">
                    <span class="flex size-14 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-lg font-semibold text-indigo-600">{{ $initials }}</span>
                    <div class="min-w-0 space-y-0.5">
                        @if ($profileUrl)
                            <a href="{{ $profileUrl }}" class="block truncate font-medium text-slate-900 hover:text-indigo-600">{{ $user->name }}</a>
                        @else
                            <p class="truncate font-medium text-slate-900">Removed account</p>
                        @endif
                        @if ($user?->email)<p class="truncate text-sm text-slate-500">{{ $user->email }}</p>@endif
                        @if ($user?->phone)<p class="text-sm text-slate-500">{{ $user->phone }}</p>@endif
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Details">
                <x-admin.info-list :items="[
                    'Ticket' => $ticket->ticket_no,
                    'Opened' => $ticket->created_at->format('d M Y, h:i A'),
                    'Last reply' => $ticket->last_reply_at->format('d M Y, h:i A').' (by '.($ticket->last_reply_by === 'admin' ? 'us' : 'them').')',
                    'Messages' => $ticket->messages->count(),
                ]" />
                @unless ($ticket->isClosed())
                    <form method="POST" action="{{ route('admin.support.close', $ticket) }}" class="mt-4"
                        onsubmit="return confirm('Close this ticket? Nobody can reply to it after that.')">
                        @csrf
                        <x-admin.button type="submit" variant="secondary" class="w-full">
                            <x-admin.icon name="check-circle" class="size-4" /> Close ticket
                        </x-admin.button>
                    </form>
                @endunless
            </x-admin.card>
        </div>
    </div>
</x-admin.layout>
