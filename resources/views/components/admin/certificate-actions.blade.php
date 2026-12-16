{{--
View / Download / Resend for one certificate (certificate page, enrollment page).
Resend asks first: email, SMS or both.

<x-admin.certificate-actions :certificate="$certificate" />
<x-admin.certificate-actions :certificate="$certificate" compact />   icons only (table rows)
--}}
@props(['certificate', 'compact' => false])
<div class="flex items-center gap-2 {{ $compact ? 'flex-nowrap' : 'flex-wrap' }} {{ $attributes->get('class') }}"
    x-data="{ resend: false }">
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
</div>
