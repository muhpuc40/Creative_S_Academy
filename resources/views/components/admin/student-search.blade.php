{{--
  Pick one active student by typing part of their name, email, phone or roll (searches as you
  type). Submits the student's id as `name`. Tells the page who was picked with a `student-picked`
  event (detail: the student as StudentPicker gives it, with their vouchers; null when cleared).

  <x-admin.student-search name="student_id" :student="$student" />
--}}
@props(['name' => 'student_id', 'label' => 'Student', 'student' => null, 'hint' => null])
@php($picked = $student ? \App\Support\StudentPicker::rows(collect([$student]))[0] : null)
<div x-data="studentSearch(@js(route('admin.students.search')), @js($picked))" x-id="['student-search']" @click.outside="open = false" {{ $attributes }}>
    <label class="mb-1.5 block text-sm font-medium text-slate-700" :for="$id('student-search')">{{ $label }}</label>
    <input type="hidden" name="{{ $name }}" :value="picked ? picked.id : ''">

    {{-- picked: who it is, and a way to change it --}}
    <template x-if="picked">
        <div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2.5 ring-1 ring-inset ring-slate-200">
            <div class="flex min-w-0 items-center gap-3">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-indigo-50 text-sm font-semibold uppercase text-indigo-600"
                      x-text="picked.name.charAt(0)"></span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium text-slate-900" x-text="picked.name"></p>
                    <p class="truncate text-xs text-slate-500" x-text="details(picked)"></p>
                </div>
            </div>
            <button type="button" @click="clear()" class="shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-500">Change</button>
        </div>
    </template>

    {{-- searching --}}
    <div x-show="!picked" class="relative">
        <x-admin.icon name="search" class="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" />
        <input type="search" x-ref="input" :id="$id('student-search')" x-model="q" autocomplete="off"
               placeholder="Search by name, email, phone or roll..."
               @input.debounce.250ms="search()" @focus="open = results.length > 0"
               @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
               @keydown.enter.prevent="pick(results[active])" @keydown.escape="open = false"
               @class([
                   'block w-full rounded-lg border-0 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 shadow-sm ring-1 ring-inset placeholder:text-slate-400 focus:ring-2 focus:ring-inset focus:outline-none',
                   'ring-slate-300 focus:ring-indigo-600' => ! $errors->has($name),
                   'ring-red-400 focus:ring-red-500' => $errors->has($name),
               ])>

        {{-- fixed to the screen, under the box: a card or popup around the search can't cut it off --}}
        <div x-show="open" x-cloak x-effect="open && place()" :style="placement"
             class="fixed z-40 max-h-72 overflow-y-auto rounded-lg bg-white py-1 shadow-lg ring-1 ring-slate-900/10">
            <template x-for="(row, i) in results" :key="row.id">
                <button type="button" @click="pick(row)" @mouseenter="active = i"
                        :class="active === i ? 'bg-indigo-50' : ''" class="block w-full px-3 py-2 text-left">
                    <span class="block text-sm font-medium text-slate-900" x-text="row.name"></span>
                    <span class="block text-xs text-slate-500" x-text="details(row)"></span>
                </button>
            </template>
            <p x-show="!results.length" class="px-3 py-2 text-sm text-slate-500" x-text="loading ? 'Searching...' : 'No active student matches.'"></p>
        </div>
    </div>

    @if ($hint && ! $errors->has($name))
        <p class="mt-1.5 text-xs text-slate-500">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('studentSearch', (url, picked = null) => ({
                    q: '',
                    results: [],
                    open: false,
                    loading: false,
                    active: 0,
                    picked,
                    placement: '',   // where the list sits on the screen: under the box

                    init() {
                        // a student given up front (old input, or the button on their page): tell the page too
                        if (this.picked) this.$nextTick(() => this.$dispatch('student-picked', this.picked));
                        // the page or a popup scrolls, or the window resizes, while the list is open: keep it under the box
                        const follow = () => this.open && this.place();
                        window.addEventListener('scroll', follow, true);
                        window.addEventListener('resize', follow);
                    },
                    place() {
                        const box = this.$refs.input.getBoundingClientRect();
                        this.placement = `top: ${box.bottom + 4}px; left: ${box.left}px; width: ${box.width}px`;
                    },
                    details(s) {
                        return [s.email, s.phone, s.roll ? 'Roll ' + s.roll : null].filter(Boolean).join(' · ');
                    },
                    async search() {
                        const q = this.q.trim();
                        if (q.length < 2) {
                            this.results = [];
                            this.open = false;
                            return;
                        }
                        this.loading = true;
                        this.open = true;
                        try {
                            const res = await fetch(url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                            if (q !== this.q.trim()) return;   // typed on: a newer search follows
                            this.results = res.ok ? (await res.json()).data : [];
                            this.active = 0;
                        } catch {
                            this.results = [];
                        } finally {
                            this.loading = false;
                        }
                    },
                    move(step) {
                        if (this.results.length) this.active = (this.active + step + this.results.length) % this.results.length;
                    },
                    pick(row) {
                        if (!row) return;
                        this.picked = row;
                        this.open = false;
                        this.q = '';
                        this.results = [];
                        this.$dispatch('student-picked', row);
                    },
                    clear() {
                        this.picked = null;
                        this.$dispatch('student-picked', null);
                        this.$nextTick(() => this.$refs.input.focus());
                    },
                }));
            });
        </script>
    @endpush
@endonce
