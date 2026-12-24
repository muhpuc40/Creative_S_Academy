{{--
    An affiliate's or instructor's money in 4 cards: on top of both the Earnings and the Payouts tab.
    Hold (waiting for its hold days) + Balance + Requested + Paid out = all they earned.
    Uses the page's $money (PayoutService::summary).
--}}
@php($tk = fn ($value) => 'Tk ' . number_format((float) $value, 2))
<div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 max-sm:[&>div]:gap-2 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&_p]:whitespace-normal max-sm:[&_p.font-semibold]:text-base max-sm:[&_p.font-semibold]:wrap-anywhere">
    <x-admin.stat-card compact label="Hold" :value="$tk($money['on_hold'])" icon="clock" hint="Not available yet" />
    <x-admin.stat-card compact label="Balance" :value="$tk($money['available'])" icon="wallet" hint="Can ask for now" />
    <x-admin.stat-card compact label="Requested" :value="$tk($money['requested'])" icon="inbox" hint="Waiting for payment" />
    <x-admin.stat-card compact label="Paid out" :value="$tk($money['paid'])" icon="send" hint="Paid so far" />
</div>
