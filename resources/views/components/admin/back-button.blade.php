{{--
  <x-admin.back-button :fallback="route('admin.orders.index')" class="shrink-0" />
  Goes back to the page the admin came from (history.back). Opened directly or in a new tab:
  the page it was first entered from, else $fallback. A form post on this page doesn't break it.
--}}
@props(['fallback'])
<x-admin.button :href="$fallback" variant="secondary" data-back-button {{ $attributes }}>
    <x-admin.icon name="arrow-left" class="size-4" /> Back
</x-admin.button>
@once
    <script>
        (() => {
            const key = 'back:' + location.pathname;
            const from = document.referrer ? new URL(document.referrer) : null;
            const cameFromOtherPage = from && from.origin === location.origin && from.pathname !== location.pathname;
            try { if (cameFromOtherPage) sessionStorage.setItem(key, document.referrer); } catch (e) {}

            document.addEventListener('click', (event) => {
                const link = event.target.closest('[data-back-button]');
                if (! link) return;
                event.preventDefault();
                if (cameFromOtherPage && history.length > 1) return history.back();
                let saved = null;
                try { saved = sessionStorage.getItem(key); } catch (e) {}
                location.href = saved || link.href;
            });
        })();
    </script>
@endonce
