{{--
View / Download / Resend for one invoice (payment page, order page).
Resend asks first: email, SMS or both.

<x-admin.invoice-actions :invoice="$invoice" />
<x-admin.invoice-actions :invoice="$invoice" compact /> icons only (table rows)
--}}
@props(['invoice', 'compact' => false])
<div class="flex items-center gap-2 {{ $compact ? 'flex-nowrap' : 'flex-wrap' }} {{ $attributes->get('class') }}"
    x-data="{ resend: false }">
    <x-admin.button :href="$invoice->url()" target="_blank" rel="noopener" variant="secondary" size="sm"
        title="View invoice">
        <x-admin.icon name="external-link" class="size-4" />@unless ($compact) View @endunless
    </x-admin.button>
    <x-admin.button :href="$invoice->downloadUrl()" variant="secondary" size="sm" title="Download">
        <x-admin.icon name="file" class="size-4" />@unless ($compact) Download @endunless
    </x-admin.button>
    <x-admin.button type="button" variant="secondary" size="sm" title="Resend" @click="resend = true">
        <x-admin.icon name="send" class="size-4" />@unless ($compact) Resend @endunless
    </x-admin.button>

    <x-admin.dialog show="resend" close="resend = false" :title="'\'Resend ' . $invoice->invoice_no . '\''"
        max-width="max-w-sm">
        <form method="POST" action="{{ route('admin.invoices.resend', $invoice) }}" class="text-left">
            @csrf
            <p class="mb-4 text-slate-600">Send this invoice to {{ $invoice->student?->name ?? 'the student' }} again
                by:</p>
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