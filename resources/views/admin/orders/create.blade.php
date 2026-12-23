{{-- Sales > New order. Needs: $courses (buyable now, with open batches), $combos (made only of them), $student (to start with, or null). --}}
@php
    $field = 'block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-600 disabled:bg-slate-50 disabled:text-slate-400';
    $config = [
        'courses' => $courses,
        'combos' => $combos,
        'quoteUrl' => route('admin.orders.quote'),
        // after a refused save, start where the admin left off
        'old' => ['combo_id' => old('combo_id'), 'items' => old('items', []), 'voucher' => old('voucher_code', '')],
    ];
@endphp
<x-admin.layout title="New order">
    <x-admin.page-header inline title="New order"
        description="Order for a student, priced exactly like their own checkout. No affiliate is credited. They get a message to pay it.">
        <x-admin.back-button :fallback="route('admin.orders.index')" />
    </x-admin.page-header>

    @if ($courses->isEmpty())
        <x-admin.card>
            <x-admin.empty-state icon="book" title="Nothing can be ordered right now"
                message="A course needs a price and a batch that is open for enrollment, with seats left." />
        </x-admin.card>
    @else
        <form method="POST" action="{{ route('admin.orders.store') }}" x-data="orderForm(@js($config))"
            x-effect="schedule()" @student-picked="pickStudent($event.detail)" @submit="submitting = true"
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
            @csrf

            <div class="space-y-6 lg:col-span-2">
                <x-admin.card title="Student">
                    <x-admin.student-search name="student_id" :student="$student" label="Who is it for?"
                        hint="Only active students. Search by part of their name, email, phone or roll." />
                </x-admin.card>

                <x-admin.card title="Courses">
                    @if ($combos->isNotEmpty())
                        {{-- courses one by one, or a combo as a whole --}}
                        <div class="mb-5 inline-flex rounded-lg bg-slate-100 p-1 text-sm font-medium">
                            <button type="button" @click="mode = 'courses'"
                                :class="mode === 'courses' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                class="rounded-md px-4 py-1.5">Courses</button>
                            <button type="button" @click="mode = 'combo'"
                                :class="mode === 'combo' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                class="rounded-md px-4 py-1.5">A combo</button>
                        </div>
                    @endif

                    {{-- courses one by one: course, batch, how it's paid --}}
                    <div x-show="mode === 'courses'" class="space-y-3">
                        <template x-for="(row, i) in rows" :key="row.key">
                            <div class="grid gap-3 rounded-lg bg-slate-50 p-3 ring-1 ring-inset ring-slate-200 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_10rem_auto]">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-600" :for="'course-' + row.key">Course</label>
                                    <select :id="'course-' + row.key" x-model="row.course_id" @change="pickCourse(row)" class="{{ $field }}">
                                        <option value="">Choose a course...</option>
                                        <template x-for="course in available(row)" :key="course.id">
                                            <option :value="course.id" x-text="course.title + ' (' + tk(course.price) + ')'" :selected="String(course.id) === row.course_id"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-600" :for="'batch-' + row.key">Batch</label>
                                    <select :id="'batch-' + row.key" x-model="row.batch_id" :disabled="!row.course_id" class="{{ $field }}">
                                        <option value="">Choose a batch...</option>
                                        <template x-for="batch in batchesOf(row.course_id)" :key="batch.id">
                                            <option :value="batch.id" x-text="batchLabel(batch)" :selected="String(batch.id) === row.batch_id"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-600" :for="'plan-' + row.key">Payment</label>
                                    <select :id="'plan-' + row.key" x-model="row.payment_plan" :disabled="!course(row.course_id)?.installments" class="{{ $field }}">
                                        <option value="full">Full payment</option>
                                        <template x-if="course(row.course_id)?.installments">
                                            <option value="installment" :selected="row.payment_plan === 'installment'">Installments</option>
                                        </template>
                                    </select>
                                </div>
                                <div class="flex items-end">
                                    <button type="button" @click="removeRow(i)" title="Remove this course"
                                        class="rounded-lg p-2 text-slate-400 hover:bg-white hover:text-red-600">
                                        <x-admin.icon name="trash" class="size-4" />
                                    </button>
                                </div>
                            </div>
                        </template>

                        <x-admin.button type="button" variant="secondary" size="sm" @click="addRow()" x-show="rows.length < courses.length">
                            <x-admin.icon name="plus" class="size-4" /> Add another course
                        </x-admin.button>
                    </div>

                    {{-- a combo: its courses are fixed, pick each one's batch; always paid in full --}}
                    @if ($combos->isNotEmpty())
                        <div x-show="mode === 'combo'" x-cloak class="space-y-3">
                            <div>
                                <label for="combo" class="mb-1.5 block text-sm font-medium text-slate-700">Combo</label>
                                <select id="combo" x-model="comboId" @change="pickCombo()" class="{{ $field }}">
                                    <option value="">Choose a combo...</option>
                                    <template x-for="combo in combos" :key="combo.id">
                                        <option :value="combo.id" x-text="combo.title" :selected="String(combo.id) === comboId"></option>
                                    </template>
                                </select>
                            </div>
                            <template x-for="id in comboCourses()" :key="id">
                                <div class="grid gap-3 rounded-lg bg-slate-50 p-3 ring-1 ring-inset ring-slate-200 sm:grid-cols-2 sm:items-center">
                                    <p class="text-sm font-medium text-slate-900" x-text="course(id)?.title"></p>
                                    <select x-model="comboBatches[id]" :aria-label="'Batch for ' + course(id)?.title" class="{{ $field }}">
                                        <option value="">Choose a batch...</option>
                                        <template x-for="batch in batchesOf(id)" :key="batch.id">
                                            <option :value="batch.id" x-text="batchLabel(batch)" :selected="String(batch.id) === comboBatches[id]"></option>
                                        </template>
                                    </select>
                                </div>
                            </template>
                            <p x-show="comboId" class="text-xs text-slate-500">A combo is one bundled price, so it is always paid in full.</p>
                        </div>
                    @endif

                    @foreach (['items', 'combo_id'] as $key)
                        @error($key)
                            <p class="mt-3 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    @endforeach
                </x-admin.card>

                <x-admin.card title="Voucher and note">
                    <div class="space-y-5">
                        <div>
                            <x-admin.input name="voucher_code" label="Voucher code (optional)" x-model="voucher" placeholder="VCH-7F3K2A"
                                hint="Only a voucher made for this student works." />
                            {{-- the student's own vouchers, one click to use --}}
                            <div x-show="vouchers.length" x-cloak class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                                <span class="text-slate-500">Their vouchers:</span>
                                <template x-for="v in vouchers" :key="v.code">
                                    <button type="button" @click="voucher = v.code"
                                        :class="voucher === v.code ? 'bg-indigo-600 text-white' : 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100'"
                                        class="rounded-full px-2.5 py-1 font-medium" x-text="v.code + ' · ' + v.label"></button>
                                </template>
                            </div>
                        </div>
                        <x-admin.textarea name="note" label="Note (optional)" rows="2" placeholder="Paying at the office on Sunday" />
                    </div>
                </x-admin.card>
            </div>

            {{-- the bill: the same numbers the student's checkout shows, worked out as the form changes --}}
            <div class="lg:sticky lg:top-24">
                <x-admin.card title="Bill">
                    <p x-show="!ready" class="text-sm text-slate-500">Pick the student, then each course and its batch, to see the bill.</p>
                    <p x-show="ready && loading && !quote && !errors.length" x-cloak class="text-sm text-slate-500">Working out the price...</p>

                    <ul x-show="errors.length" x-cloak class="space-y-1 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-inset ring-red-600/20">
                        <template x-for="error in errors" :key="error">
                            <li x-text="error"></li>
                        </template>
                    </ul>

                    <template x-if="quote && !errors.length">
                        <div class="space-y-4 text-sm transition" :class="loading ? 'opacity-50' : ''">
                            <template x-for="item in quote.items" :key="item.course_id">
                                <div class="border-b border-slate-100 pb-3">
                                    <p class="font-medium text-slate-900" x-text="item.course_title"></p>
                                    <p class="text-xs text-slate-500" x-text="item.batch_name + ' · ' + (item.payment_plan === 'installment' ? 'Installments' : 'Full payment')"></p>
                                    <div class="mt-2 space-y-0.5">
                                        <p class="flex justify-between"><span class="text-slate-500">Price</span><span x-text="tk(item.sale_price)"></span></p>
                                        <p x-show="item.combo_discount > 0" class="flex justify-between text-emerald-700"><span>Combo discount</span><span x-text="'− ' + tk(item.combo_discount)"></span></p>
                                        <p x-show="item.voucher_discount > 0" class="flex justify-between text-emerald-700"><span>Voucher discount</span><span x-text="'− ' + tk(item.voucher_discount)"></span></p>
                                        <p class="flex justify-between font-medium text-slate-900"><span>To pay</span><span x-text="tk(item.net_price)"></span></p>
                                    </div>
                                    <ul x-show="item.installments.length > 1" class="mt-2 space-y-0.5 rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-600">
                                        <template x-for="due in item.installments" :key="due.sequence">
                                            <li class="flex justify-between gap-3"><span x-text="due.title"></span><span x-text="tk(due.amount)"></span></li>
                                        </template>
                                    </ul>
                                </div>
                            </template>

                            <div class="space-y-1">
                                <p class="flex justify-between"><span class="text-slate-500">Subtotal</span><span x-text="tk(quote.subtotal)"></span></p>
                                <p x-show="quote.combo_discount > 0" class="flex justify-between text-emerald-700"><span>Combo discount</span><span x-text="'− ' + tk(quote.combo_discount)"></span></p>
                                <p x-show="quote.voucher_discount > 0" class="flex justify-between text-emerald-700"><span>Voucher discount</span><span x-text="'− ' + tk(quote.voucher_discount)"></span></p>
                                <p class="flex justify-between border-t border-slate-100 pt-2 text-base font-semibold text-slate-900"><span>Total</span><span x-text="tk(quote.total)"></span></p>
                            </div>
                            <p x-show="quote.total <= 0" class="rounded-lg bg-green-50 px-3 py-2 text-xs text-green-700">Nothing to pay: its courses open as soon as you create it.</p>
                        </div>
                    </template>

                    <div class="mt-5 border-t border-slate-100 pt-4">
                        <x-admin.button type="submit" class="w-full justify-center" ::disabled="!canSubmit">
                            <span x-text="submitting ? 'Creating...' : 'Create order'"></span>
                        </x-admin.button>
                        <p class="mt-2 text-xs text-slate-500">The student gets a message to pay it. An unpaid order expires after 24 hours, as usual.</p>
                    </div>
                </x-admin.card>
            </div>

            {{-- what is sent (the payload): the combo, and one row per course --}}
            <template x-if="payload.combo_id">
                <input type="hidden" name="combo_id" :value="payload.combo_id">
            </template>
            <template x-for="(item, i) in payload.items" :key="i">
                <div class="hidden">
                    <input type="hidden" :name="'items[' + i + '][course_id]'" :value="item.course_id">
                    <input type="hidden" :name="'items[' + i + '][batch_id]'" :value="item.batch_id">
                    <input type="hidden" :name="'items[' + i + '][payment_plan]'" :value="item.payment_plan">
                </div>
            </template>
        </form>

        @push('scripts')
            <script>
                document.addEventListener('alpine:init', () => {
                    Alpine.data('orderForm', (config) => ({
                        courses: config.courses,   // [{ id, title, price, installments, batches: [{ id, name, starts, seats_left }] }]
                        combos: config.combos,     // [{ id, title, course_ids }]
                        mode: config.old.combo_id ? 'combo' : 'courses',
                        rows: [],
                        nextKey: 1,
                        comboId: config.old.combo_id ? String(config.old.combo_id) : '',
                        comboBatches: {},          // course id -> batch id, in combo mode
                        studentId: null,
                        vouchers: [],
                        voucher: config.old.voucher || '',
                        quote: null,
                        errors: [],
                        loading: false,
                        submitting: false,
                        timer: null,

                        init() {
                            const old = config.old.items || [];
                            if (config.old.combo_id) {
                                old.forEach((item) => this.comboBatches[item.course_id] = String(item.batch_id || ''));
                            } else {
                                old.forEach((item) => this.addRow(item));
                            }
                            if (!this.rows.length) this.addRow();
                        },

                        course(id) {
                            return this.courses.find((c) => String(c.id) === String(id));
                        },
                        batchesOf(id) {
                            return this.course(id)?.batches ?? [];
                        },
                        batchLabel(batch) {
                            return batch.name + (batch.starts ? ' · starts ' + batch.starts : '') + (batch.seats_left !== null ? ' · ' + batch.seats_left + ' seats left' : '');
                        },
                        // a course can be in the order once: hide those picked in the other rows
                        available(row) {
                            return this.courses.filter((c) => String(c.id) === row.course_id || !this.rows.some((r) => r.course_id === String(c.id)));
                        },
                        addRow(from = {}) {
                            this.rows.push({
                                key: this.nextKey++,
                                course_id: from.course_id ? String(from.course_id) : '',
                                batch_id: from.batch_id ? String(from.batch_id) : '',
                                payment_plan: from.payment_plan || 'full',
                            });
                        },
                        removeRow(i) {
                            this.rows.splice(i, 1);
                            if (!this.rows.length) this.addRow();
                        },
                        // a course with one open batch: that batch is picked for you
                        onlyBatch(courseId) {
                            const batches = this.batchesOf(courseId);
                            return batches.length === 1 ? String(batches[0].id) : '';
                        },
                        // a new course: its only batch picked; no installments -> full payment
                        pickCourse(row) {
                            row.batch_id = this.onlyBatch(row.course_id);
                            if (!this.course(row.course_id)?.installments) row.payment_plan = 'full';
                        },
                        comboCourses() {
                            return this.combos.find((c) => String(c.id) === this.comboId)?.course_ids ?? [];
                        },
                        // a new combo: each course's only batch picked
                        pickCombo() {
                            this.comboBatches = Object.fromEntries(this.comboCourses().map((id) => [id, this.onlyBatch(id)]));
                        },
                        pickStudent(student) {
                            this.studentId = student ? student.id : null;
                            this.vouchers = student ? student.vouchers : [];
                        },

                        // the order as the server takes it (same fields as the student's checkout)
                        get items() {
                            if (this.mode === 'combo') {
                                return this.comboCourses().map((id) => ({ course_id: id, batch_id: this.comboBatches[id] ? Number(this.comboBatches[id]) : '', payment_plan: 'full' }));
                            }
                            return this.rows.filter((r) => r.course_id).map((r) => ({ course_id: Number(r.course_id), batch_id: r.batch_id ? Number(r.batch_id) : '', payment_plan: r.payment_plan }));
                        },
                        get payload() {
                            return {
                                student_id: this.studentId,
                                combo_id: this.mode === 'combo' && this.comboId ? Number(this.comboId) : null,
                                items: this.items,
                                voucher_code: this.voucher.trim() || null,
                            };
                        },
                        get ready() {
                            return Boolean(this.studentId) && this.items.length > 0 && this.items.every((i) => i.batch_id);
                        },
                        get canSubmit() {
                            return this.ready && this.quote !== null && !this.errors.length && !this.loading && !this.submitting;
                        },

                        // x-effect on the form runs this, and again whenever the payload it reads here changes:
                        // the price is asked for shortly after the last change
                        schedule() {
                            const body = JSON.stringify(this.payload);
                            clearTimeout(this.timer);
                            if (!this.ready) {
                                this.quote = null;
                                this.errors = [];
                                return;
                            }
                            this.loading = true;
                            this.timer = setTimeout(() => this.fetchQuote(body), 300);
                        },
                        async fetchQuote(body) {
                            try {
                                const res = await fetch(config.quoteUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        Accept: 'application/json',
                                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    },
                                    body,
                                });
                                if (body !== JSON.stringify(this.payload)) return;   // changed meanwhile: a newer price follows
                                const data = await res.json().catch(() => ({}));
                                if (res.ok) {
                                    this.quote = data;
                                    this.errors = [];
                                } else {
                                    this.quote = null;
                                    this.errors = res.status === 422
                                        ? [...new Set(Object.values(data.errors || {}).flat())]
                                        : [res.status === 419 ? 'This page is out of date. Reload it and try again.' : 'Could not work out the price. Try again.'];
                                }
                            } catch {
                                this.quote = null;
                                this.errors = ['Could not reach the server. Check the connection and try again.'];
                            } finally {
                                if (body === JSON.stringify(this.payload)) this.loading = false;
                            }
                        },
                        tk(amount) {
                            return 'Tk ' + Number(amount).toLocaleString('en-US', { maximumFractionDigits: 2 });
                        },
                    }));
                });
            </script>
        @endpush
    @endif
</x-admin.layout>
