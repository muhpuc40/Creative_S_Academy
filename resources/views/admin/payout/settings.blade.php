<x-admin.layout title="Payout settings">
    <x-admin.page-header title="Payout settings"
        description="Who gets what from every sale, and how affiliates and instructors are paid." />

    <form method="POST" action="{{ route('admin.payout-settings.update') }}" class="space-y-6"
          x-data="{
              affiliate: {{ (float) old('affiliate.commission_percent', $affiliate->commission_percent) }},
              instructor: {{ (float) old('instructor.commission_percent', $instructor->commission_percent) }},
              get admin() { return Math.round((100 - (+this.affiliate || 0) - (+this.instructor || 0)) * 100) / 100 },
          }">
        @csrf
        @method('PUT')

        {{-- the split of 100%: admin keeps what is left --}}
        <x-admin.card title="Commission split">
            <div class="flex h-4 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                <div class="bg-indigo-600 transition-all" :style="`width: ${Math.max(admin, 0)}%`"></div>
                <div class="bg-emerald-500 transition-all" :style="`width: ${Math.min(+instructor || 0, 100)}%`"></div>
                <div class="bg-amber-400 transition-all" :style="`width: ${Math.min(+affiliate || 0, 100)}%`"></div>
            </div>
            <dl class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full bg-indigo-600"></span>
                    <dt class="text-sm text-slate-600">Admin</dt>
                    <dd class="ml-auto text-sm font-semibold sm:ml-0" :class="admin < 0 ? 'text-red-600' : 'text-slate-900'" x-text="`${admin}%`">{{ \App\Models\PayoutSetting::adminPercent() }}%</dd>
                </div>
                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full bg-emerald-500"></span>
                    <dt class="text-sm text-slate-600">Instructor</dt>
                    <dd class="ml-auto text-sm font-semibold text-slate-900 sm:ml-0" x-text="`${+instructor || 0}%`"></dd>
                </div>
                <div class="flex items-center gap-2">
                    <span class="size-3 rounded-full bg-amber-400"></span>
                    <dt class="text-sm text-slate-600">Affiliate</dt>
                    <dd class="ml-auto text-sm font-semibold text-slate-900 sm:ml-0" x-text="`${+affiliate || 0}%`"></dd>
                </div>
            </dl>
            <p class="mt-4 text-xs font-medium text-red-600" x-show="admin < 0" x-cloak>
                Affiliate and instructor together can't be more than 100%.
            </p>
        </x-admin.card>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            @foreach (['affiliate' => $affiliate, 'instructor' => $instructor] as $type => $row)
                @php
                    $who = $type === 'affiliate' ? 'affiliates' : 'instructors';
                    $methods = old("{$type}.payout_methods", $row->payout_methods ?? []);
                @endphp
                <x-admin.card :title="ucfirst($type)">
                    <div class="space-y-5">
                        <div class="space-y-3">
                            <x-admin.checkbox name="{{ $type }}[is_active]" :checked="$row->is_active"
                                :label="$type === 'affiliate' ? 'Affiliate program is on' : 'Instructors earn commission'" />
                            <x-admin.checkbox name="{{ $type }}[auto_approve]" :checked="$row->auto_approve"
                                :label="'Approve new '.$who.' automatically'" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-admin.input name="{{ $type }}[commission_percent]" id="{{ $type }}_commission_percent" type="number"
                                step="0.01" min="0" max="100" label="Commission (%)" :value="$row->commission_percent"
                                x-model="{{ $type }}" hint="Share of every verified payment." />
                            <x-admin.input name="{{ $type }}[hold_days]" id="{{ $type }}_hold_days" type="number" min="0" max="365"
                                label="Hold (days)" :value="$row->hold_days" :hint="$type === 'affiliate' ? 'Wait after each verified payment. 0 = at once.' : 'Wait after you settle a batch. 0 = at once.'" />
                            <x-admin.input name="{{ $type }}[payout_day]" id="{{ $type }}_payout_day" type="number" min="1" max="28"
                                label="Payout day" :value="$row->payout_day" hint="Day of the month, 1 to 28." />
                            <x-admin.input name="{{ $type }}[min_payout_amount]" id="{{ $type }}_min_payout_amount" type="number"
                                step="100" min="100" label="Minimum payout (Tk)" :value="(int) $row->min_payout_amount"
                                hint="A multiple of 100. Payouts are asked in multiples of 100." />
                        </div>

                        <fieldset>
                            <legend class="mb-2 text-sm font-medium text-slate-700">Payout methods</legend>
                            <div class="space-y-2">
                                @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                    <label class="flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" name="{{ $type }}[payout_methods][]" value="{{ $method->value }}"
                                               @checked(in_array($method->value, $methods, true))
                                               class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                                        <span>{{ $method->payoutLabel() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error("{$type}.payout_methods")
                                <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        <p class="border-t border-slate-100 pt-3 text-xs text-slate-500">
                            @if ($row->updatedBy)
                                Last updated by {{ $row->updatedBy->name }} on {{ $row->updated_at->format('d M Y, h:i A') }}
                            @else
                                Not changed since setup.
                            @endif
                        </p>
                    </div>
                </x-admin.card>
            @endforeach
        </div>

        <div class="flex justify-end border-t border-slate-200 pt-4">
            <x-admin.button type="submit">Save settings</x-admin.button>
        </div>
    </form>
</x-admin.layout>
