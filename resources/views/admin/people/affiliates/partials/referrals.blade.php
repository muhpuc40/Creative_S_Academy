{{-- Referrals tab: all-time numbers, the students who signed up through their link, then every link click. --}}
<div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-5 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&>div:last-child]:col-span-2 max-sm:[&_p]:whitespace-normal">
    <x-admin.stat-card compact label="Link clicks" :value="$referrals['clicks']" icon="link" />
    <x-admin.stat-card compact label="Visitors" :value="$referrals['visitors']" icon="eye" hint="Different people" />
    <x-admin.stat-card compact label="Sign-ups" :value="$referrals['signups']" icon="users" />
    <x-admin.stat-card compact label="Bought" :value="$referrals['bought']" icon="check-circle" hint="Sign-ups who paid" />
    <x-admin.stat-card compact label="Conversion" :value="$referrals['conversion'] . '%'" icon="percent" hint="Sign-ups per visitors" />
</div>

<x-admin.card title="Referred students" :padded="false">
    @if ($signups->isEmpty())
        <x-admin.empty-state icon="users" title="No sign-ups yet" message="Students who register through this affiliate's link show up here." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
            <x-slot:head>
                <th>Student</th>
                <th>Came from</th>
                <th>Signed up</th>
                <th>Status</th>
            </x-slot:head>
            @foreach ($signups as $signup)
                @php
                    $click = $signup->click;
                    $status = match (true) {
                        $signup->status === \App\Enums\AttributionStatus::Converted => ['Bought', 'green'],
                        $signup->isActive() => ['Not bought yet', 'amber'],
                        default => ['Expired', 'gray'],
                    };
                @endphp
                <tr>
                    <td>
                        @if ($signup->student)
                            <a href="{{ route('admin.students.show', $signup->student) }}" class="font-medium text-slate-900 hover:text-indigo-600">{{ $signup->student->name }}</a>
                            <p class="text-xs text-slate-500">{{ $signup->student->email }}</p>
                        @else
                            <span class="text-slate-400">Deleted account</span>
                        @endif
                    </td>
                    <td class="text-slate-500 max-sm:min-w-52 max-sm:whitespace-normal!">{{ $click?->course?->title ?? ($click?->landing_path === '/' ? 'Home' : ($click?->landing_path ?? '—')) }}</td>
                    <td class="whitespace-nowrap text-slate-500">{{ $signup->created_at->format('d M Y') }}</td>
                    <td>
                        <x-admin.badge :color="$status[1]">{{ $status[0] }}</x-admin.badge>
                        @if ($status[0] === 'Not bought yet')
                            <p class="mt-1 text-xs text-slate-400">Link counts until {{ $signup->expires_at->format('d M Y') }}</p>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>

@if ($signups->hasPages())
    <div class="mt-4">{{ $signups->links() }}</div>
@endif

<x-admin.card title="All link clicks" :padded="false" class="mt-6">
    @if ($clickList->isEmpty())
        <x-admin.empty-state icon="link" title="No clicks yet" message="Every visit through this affiliate's link shows up here." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
            <x-slot:head>
                <th>Time</th>
                <th>Opened</th>
                <th>Came from</th>
                <th>Device</th>
                <th>Visitor</th>
                <th>Result</th>
            </x-slot:head>
            @foreach ($clickList as $click)
                @php
                    [$browser, $platform] = \App\Support\UserAgent::describe((string) $click->user_agent);
                    $from = $click->referer ? (parse_url($click->referer, PHP_URL_HOST) ?: $click->referer) : null;
                    $page = $click->course?->title ?? ($click->landing_path === '/' ? 'Home' : ($click->landing_path ?? '—'));
                    $student = $click->attribution?->student;
                @endphp
                <tr>
                    <td class="whitespace-nowrap text-slate-500">
                        {{ $click->created_at->format('d M Y') }}
                        <p class="text-xs text-slate-400">{{ $click->created_at->format('h:i A') }}</p>
                    </td>
                    <td class="max-sm:min-w-52 max-sm:whitespace-normal!">
                        <span class="text-slate-700">{{ $page }}</span>
                        @if ($click->landing_path && $click->landing_path !== '/')
                            <p class="text-xs text-slate-400">{{ $click->landing_path }}</p>
                        @endif
                    </td>
                    <td class="text-slate-500">{{ $from ? preg_replace('/^www\./', '', $from) : 'Direct / app' }}</td>
                    <td class="whitespace-nowrap text-slate-500">{{ $click->user_agent ? "{$browser} · {$platform}" : '—' }}</td>
                    <td class="whitespace-nowrap font-mono text-xs text-slate-500" title="The same code means the same visitor (browser)">{{ \Illuminate\Support\Str::upper(substr($click->visitor_token, 0, 8)) }}</td>
                    <td class="whitespace-nowrap">
                        @if ($student)
                            <x-admin.badge color="green">Signed up</x-admin.badge>
                            <a href="{{ route('admin.students.show', $student) }}" class="mt-1 block text-xs text-indigo-600 hover:underline">{{ $student->name }}</a>
                        @elseif ($click->attribution)
                            <x-admin.badge color="green">Signed up</x-admin.badge>
                        @else
                            <span class="text-xs text-slate-400">Visit only</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>

@if ($clickList->hasPages())
    <div class="mt-4">{{ $clickList->links() }}</div>
@endif
