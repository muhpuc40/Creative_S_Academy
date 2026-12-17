{{--
View / Download / Resend (and Reject) for one certificate (certificate page, enrollment page).
Resend asks first: email, SMS or both. Reject asks for the reason in a popup. A rejected
certificate gets none of these (its page and PDF don't open, and it isn't sent); with `reject`,
it gets Restore in their place.

<x-admin.certificate-actions :certificate="$certificate" />
<x-admin.certificate-actions :certificate="$certificate" reject />    + Reject / Restore (the certificate page)
<x-admin.certificate-actions :certificate="$certificate" compact />   icons only (table rows)
--}}
@props(['certificate', 'compact' => false, 'reject' => false])
@if ($certificate->isRejected())
    @if ($reject)
        <form method="POST" action="{{ route('admin.certificates.restore', $certificate->id) }}" class="{{ $attributes->get('class') }}"
            onsubmit="return confirm('Restore this certificate? Its page and PDF will open again.')">
            @csrf
            @method('DELETE')
            <x-admin.button type="submit" variant="secondary" size="sm">
                <x-admin.icon name="check" class="size-4" /> Restore
            </x-admin.button>
        </form>
    @endif
@else
<div class="flex items-center gap-2 {{ $compact ? 'flex-nowrap' : 'flex-wrap' }} {{ $attributes->get('class') }}"
    x-data="{ resend: false, reject: @js($reject && $errors->has('reason')) }">
    <x-admin.button :href="$certificate->url()" target="_blank" rel="noopener" variant="secondary" size="sm"
        title="Open the public page">
        <x-admin.icon name="external-link" class="size-4" />@unless ($compact) Public page @endunless
    </x-admin.button>
    <x-admin.button :href="$certificate->downloadUrl()" variant="secondary" size="sm" title="Download PDF">
        <x-admin.icon name="file" class="size-4" />@unless ($compact) Download @endunless
    </x-admin.button>
    <x-admin.button type="button" variant="secondary" size="sm" title="Resend" @click="resend = true">
        <x-admin.icon name="send" class="size-4" />@unless ($compact) Resend @endunless
    </x-admin.button>
    @if ($reject)
        <x-admin.button type="button" variant="danger" size="sm" title="Reject" @click="reject = true">
            <x-admin.icon name="x" class="size-4" /> Reject
        </x-admin.button>
    @endif

    <x-admin.dialog show="resend" close="resend = false" :title="'\'Resend ' . $certificate->certificate_no . '\''"
        max-width="max-w-sm">
        <form method="POST" action="{{ route('admin.certificates.resend', $certificate->id) }}" class="text-left">
            @csrf
            <p class="mb-4 text-slate-600">Send this certificate to {{ $certificate->student?->name ?? 'the student' }} again by:</p>
            <div class="grid gap-2">
                <x-admin.button type="submit" name="channel" value="email" variant="secondary">
                    <x-admin.icon name="mail" class="size-4" /> Email (with the PDF)
                </x-admin.button>
                <x-admin.button type="submit" name="channel" value="sms" variant="secondary">
                    <x-admin.icon name="phone" class="size-4" /> SMS (with the link)
                </x-admin.button>
                <x-admin.button type="submit" name="channel" value="both">
                    <x-admin.icon name="send" class="size-4" /> Both
                </x-admin.button>
            </div>
        </form>
    </x-admin.dialog>

    @if ($reject)
        <x-admin.dialog show="reject" close="reject = false" :title="'\'Reject ' . $certificate->certificate_no . '\''">
            <form method="POST" action="{{ route('admin.certificates.reject', $certificate->id) }}" class="text-left">
                @csrf
                <p class="mb-4 text-slate-600">Its page and PDF stop working. Nothing is sent to the student. You can restore it later.</p>
                <label for="reject-reason" class="mb-1 block font-medium text-slate-700">Reason (only admins see this)</label>
                <textarea id="reject-reason" name="reason" rows="3" required maxlength="500" x-effect="reject && $nextTick(() => $el.focus())"
                    class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-red-600"
                    placeholder="e.g. Issued by mistake: the payment was refunded">{{ old('reason') }}</textarea>
                @error('reason')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
                <div class="mt-4 flex justify-end gap-2">
                    <x-admin.button type="button" variant="secondary" @click="reject = false">Cancel</x-admin.button>
                    <x-admin.button type="submit" variant="danger">Confirm reject</x-admin.button>
                </div>
            </form>
        </x-admin.dialog>
    @endif
</div>
@endif
