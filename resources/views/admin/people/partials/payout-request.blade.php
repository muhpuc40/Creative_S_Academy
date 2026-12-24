{{--
    Sales > Payouts, one request's page: a request waiting for the admin: the amount, where to send it, Mark as paid / Reject (with their dialogs).
    @include('admin.people.partials.payout-request', ['type' => 'instructor', 'payout' => $payout, 'details' => $profile])
    type = affiliate | instructor; details = the profile row with their payment account.
    After a validation error the same dialog opens again (_payout).
--}}
@php
    $amount = 'Tk ' . number_format((float) $payout->amount, 2);
    $isBank = $details->payout_method === 'bank';
    $days = (int) $payout->requested_at->copy()->startOfDay()->diffInDays(today());
    $waiting = $days === 0 ? 'Requested today' : 'Waiting ' . $days . ' ' . \Illuminate\Support\Str::plural('day', $days);
    $sendTo = array_filter([
        'Method' => \App\Enums\PaymentMethod::tryFrom((string) $details->payout_method)?->label(),
        $isBank ? 'Bank' : 'Provider' => $details->payout_provider,
        'Branch' => $isBank ? $details->payout_branch : null,
        'Account holder' => $details->payout_account_name,
    ]);
@endphp
<section class="flex flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-amber-300"
    x-data="{
        dialog: {{ \Illuminate\Support\Js::from($errors->any() ? old('_payout') : null) }},
        copied: false,
        copy(text) {
            // navigator.clipboard only exists on https / localhost, so fall back to a hidden field
            if (navigator.clipboard) { navigator.clipboard.writeText(text); }
            else { const t = document.createElement('textarea'); t.value = text; document.body.append(t); t.select(); document.execCommand('copy'); t.remove(); }
            this.copied = true; setTimeout(() => this.copied = false, 1500);
        },
    }">
    <header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-amber-200 bg-amber-50 px-5 py-3">
        <h2 class="text-base font-semibold text-slate-900">Payout request</h2>
        <p class="text-sm text-amber-800">{{ $payout->requested_at->format('d M Y, g:i A') }} · {{ $waiting }}</p>
    </header>
    <div class="flex-1 space-y-5 p-5">
        <div>
            <p class="text-sm text-slate-500">Amount</p>
            <p class="text-2xl font-semibold text-slate-900">{{ $amount }}</p>
        </div>
        <div class="min-w-0">
            <p class="text-sm text-slate-500">Send to</p>
            @if ($details->payout_account)
                <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="text-lg font-semibold text-slate-900 wrap-anywhere">{{ $details->payout_account }}</span>
                    <x-admin.button variant="secondary" size="sm" @click="copy({{ \Illuminate\Support\Js::from($details->payout_account) }})">
                        <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                    </x-admin.button>
                </div>
                <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                    @foreach ($sendTo as $label => $value)
                        <div class="flex gap-1.5"><dt class="text-slate-500">{{ $label }}:</dt><dd class="text-slate-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @else
                <p class="mt-0.5 text-sm text-red-600">No payment account on their profile. Add it before you send the money.</p>
            @endif
        </div>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-3">
        <x-admin.button variant="secondary" @click="dialog = 'reject'">Reject</x-admin.button>
        <x-admin.button @click="dialog = 'pay'" :disabled="! $details->payout_account"><x-admin.icon name="check" class="size-4" /> Mark as paid</x-admin.button>
    </div>

    <x-admin.dialog show="dialog === 'pay'" close="dialog = null" title="'Mark as paid'">
        <form method="POST" action="{{ route('admin.payout-requests.pay', [$type, $payout->id]) }}" class="space-y-4">
            @csrf @method('PATCH')
            <input type="hidden" name="_payout" value="pay">
            <input type="hidden" name="account" value="{{ $details->payout_account }}">
            <p>Send <strong class="text-slate-900">{{ $amount }}</strong> to <strong class="text-slate-900">{{ trim($details->payout_provider . ' ' . $details->payout_account) }}</strong> first, then save it here. This can't be undone.</p>
            <x-admin.input name="trx_id" id="payout-trx-id" label="Transaction ID" maxlength="60" autocomplete="off" required />
            <x-admin.textarea name="note" id="payout-note" label="Note (optional, they see it)" rows="2" maxlength="1000" />
            <div class="flex justify-end gap-2 pt-1">
                <x-admin.button variant="secondary" @click="dialog = null">Cancel</x-admin.button>
                <x-admin.button type="submit">Mark as paid</x-admin.button>
            </div>
        </form>
    </x-admin.dialog>

    <x-admin.dialog show="dialog === 'reject'" close="dialog = null" title="'Reject payout request'">
        <form method="POST" action="{{ route('admin.payout-requests.reject', [$type, $payout->id]) }}" class="space-y-4">
            @csrf @method('PATCH')
            <input type="hidden" name="_payout" value="reject">
            <p><strong class="text-slate-900">{{ $amount }}</strong> goes back to their balance and they can ask again.</p>
            <x-admin.textarea name="reason" id="payout-reason" label="Reason (they see it)" rows="3" maxlength="255" required />
            <div class="flex justify-end gap-2 pt-1">
                <x-admin.button variant="secondary" @click="dialog = null">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="danger">Reject</x-admin.button>
            </div>
        </form>
    </x-admin.dialog>
</section>
