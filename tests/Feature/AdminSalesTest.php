<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Enums\InstallmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Http\Requests\Api\PaymentSubmitRequest;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliateConversion;
use App\Models\AffiliateProfile;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\PaymentCombo;
use App\Models\PaymentVoucher;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Payment\PaymentService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Sales: an admin orders for a student and records the payments they receive, through the
 * student's own checkout and payment code. An admin's order never credits an affiliate.
 */
class AdminSalesTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Student $student;
    private Course $course;
    private Batch $batch;
    private Affiliate $referrer;      // the affiliate whose link the student came through
    private PaymentAccount $office;   // cash taken at the office

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();   // invoice email / SMS jobs
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->admin = Admin::firstOrFail();
        $this->actingAs($this->admin, 'web');

        $this->course = Course::where('slug', 'full-stack-web-development')->firstOrFail();
        $this->batch = Batch::where('course_list_id', $this->course->id)->firstOrFail();
        $this->student = $this->makeStudent('Nusrat Jahan', 'nusrat@example.com', '01812345678');
        $this->office = PaymentAccount::create(['method' => 'cash', 'account_name' => 'Office cash desk', 'is_active' => false]);

        // the student came through an affiliate's link (an open referral, 30 days)
        PayoutSetting::forAffiliates()->update(['is_active' => true, 'commission_percent' => 10]);
        $this->referrer = Affiliate::forceCreate(['name' => 'Rafiq Link', 'email' => 'rafiq@example.com', 'phone' => '01812340001', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->referrer->id, 'ref_code' => 'RAFIQ1', 'status' => AffiliateStatus::Approved]);
        $click = AffiliateClick::create(['affiliate_id' => $this->referrer->id, 'visitor_token' => 'v1', 'landing_path' => '/']);
        AffiliateAttribution::create(['affiliate_id' => $this->referrer->id, 'student_id' => $this->student->id, 'affiliate_click_id' => $click->id,
            'visitor_token' => 'v1', 'status' => AttributionStatus::Open, 'expires_at' => now()->addDays(30)]);
    }

    private function makeStudent(string $name, string $email, string $phone, string $status = 'active'): Student
    {
        return Student::create(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => 'secret123', 'status' => $status, 'verified_at' => now(), 'verified_channel' => 'email']);
    }

    private function otherCourse(): Course
    {
        return Course::where('slug', '!=', $this->course->slug)->firstOrFail();
    }

    private function items(string $plan = 'installment', ?Course $course = null): array
    {
        $course ??= $this->course;

        return [['course_id' => $course->id, 'batch_id' => Batch::where('course_list_id', $course->id)->value('id'), 'payment_plan' => $plan]];
    }

    private function adminOrder(?string $note = null, ?Course $course = null): Order
    {
        return app(CheckoutService::class)->checkout($this->student, null, $this->items(course: $course), null, $this->admin, $note);
    }

    private function firstDue(Order $order)
    {
        return $order->items->first()->installments->sortBy('sequence')->first();
    }

    /** Cash taken at the office for these dues, as PaymentService takes it. */
    private function cash(Order $order, array $dueIds, string $receipt = 'RCPT-1001'): array
    {
        return [
            'amount' => (float) $order->items->flatMap->installments->whereIn('id', $dueIds)->sum('amount'),
            'method' => 'cash',
            'payment_account_id' => $this->office->id,
            'trx_id' => $receipt,
            'note' => 'Paid at the Agrabad office',
        ];
    }

    // ------------------------------------------------------------------ Step 1: the order

    public function test_an_admin_order_is_priced_like_the_students_own_and_says_who_made_it(): void
    {
        $quote = app(CheckoutService::class)->quote($this->student, null, $this->items(), null);
        $order = $this->adminOrder('Called in, wants the evening batch');

        $this->assertSame((float) $quote['total'], (float) $order->total);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertEqualsWithDelta(now()->addHours(Order::PAYMENT_WINDOW_HOURS)->timestamp, $order->expires_at->timestamp, 5);   // the usual 24 hours
        $this->assertSame("Created by admin {$this->admin->name}.\nCalled in, wants the evening batch", $order->note);

        $this->assertSame("Created by admin {$this->admin->name}.", $this->adminOrder(course: $this->otherCourse())->note);   // no note of their own
    }

    public function test_an_admin_order_never_credits_an_affiliate(): void
    {
        $order = $this->adminOrder();
        $this->assertNull($order->affiliate_attribution_id);

        app(PaymentService::class)->record($this->admin, $order, [$this->firstDue($order)->id], $this->cash($order, [$this->firstDue($order)->id]));
        $this->assertSame(0, AffiliateConversion::count());
        $this->assertSame(0, AffiliateCommission::count());

        // the student's own order still credits the link they came through, also when an admin records its payment
        $own = app(CheckoutService::class)->checkout($this->student, null, $this->items(course: $this->otherCourse()), null);
        $this->assertSame($this->referrer->id, $own->attribution->affiliate_id);
        $this->assertNull($own->note);
        app(PaymentService::class)->record($this->admin, $own, [$this->firstDue($own)->id], $this->cash($own, [$this->firstDue($own)->id], 'RCPT-2'));
        $this->assertSame([$this->referrer->id], AffiliateCommission::pluck('affiliate_id')->all());
    }

    // ------------------------------------------------------------------ Step 1: the bill (quote)

    public function test_the_admin_quote_is_the_students_quote(): void
    {
        $admin = $this->postJson(route('admin.orders.quote'), ['student_id' => $this->student->id, 'items' => $this->items()])->assertOk()->json();

        $token = $this->student->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $own = $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/v1/student/checkout/quote', ['items' => $this->items()])->assertOk()->json();

        $this->assertSame($own, $admin);
        $this->assertGreaterThan(1, count($admin['items'][0]['installments']));
        $this->assertSame(0, Order::count());   // nothing saved
    }

    public function test_the_admin_quote_speaks_about_the_student(): void
    {
        $quote = fn (array $body) => $this->postJson(route('admin.orders.quote'), $body + ['items' => $this->items()]);

        $quote([])->assertStatus(422)->assertJsonValidationErrors(['student_id' => 'Pick the student.']);

        $this->student->update(['status' => 'suspended']);
        $quote(['student_id' => $this->student->id])->assertStatus(422)->assertJsonValidationErrors(['student_id' => 'Pick an active student.']);
        $this->student->update(['status' => 'active']);

        $this->adminOrder();
        $quote(['student_id' => $this->student->id])
            ->assertStatus(422)->assertJsonValidationErrors(['items' => "This student already has an order for \"{$this->course->title}\"."]);

        $other = $this->makeStudent('Other', 'other@example.com', '01812345679');
        $voucher = PaymentVoucher::create(['student_id' => $other->id, 'code' => 'OTHER10', 'title' => 'For someone else', 'amount_type' => 'flat', 'amount' => 100, 'status' => 'active', 'expires_at' => now()->addWeek()]);
        $this->postJson(route('admin.orders.quote'), ['student_id' => $this->student->id, 'items' => $this->items(course: $this->otherCourse()), 'voucher_code' => $voucher->code])
            ->assertStatus(422)->assertJsonValidationErrors(['voucher_code' => 'This voucher code is not valid for this student.']);
    }

    public function test_the_admin_quote_is_admin_only(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->postJson(route('admin.orders.quote'), ['student_id' => $this->student->id, 'items' => $this->items()])->assertUnauthorized();
    }

    // ------------------------------------------------------------------ Step 1: recording a payment

    public function test_a_recorded_payment_is_approved_at_once(): void
    {
        $order = $this->adminOrder();
        $due = $this->firstDue($order);

        $payment = app(PaymentService::class)->record($this->admin, $order, [$due->id], $this->cash($order, [$due->id]));

        $this->assertSame(PaymentStatus::Verified, $payment->status);
        $this->assertSame($this->admin->id, $payment->verified_by);
        $this->assertSame($this->student->id, $payment->student_id);
        $this->assertSame("Recorded by admin {$this->admin->name}.\nPaid at the Agrabad office", $payment->note);
        $this->assertSame(InstallmentStatus::Paid, $due->fresh()->status);
        $this->assertSame(OrderStatus::PartiallyPaid, $order->fresh()->status);
        $this->assertTrue(Enrollment::where('order_item_id', $order->items->first()->id)->exists());   // the course opened
        $this->assertTrue(Invoice::where('payment_list_id', $payment->id)->exists());
        $this->assertSame(['payment_verified'], $this->student->notifications()->pluck('type')->all());
    }

    public function test_a_recorded_payment_keeps_the_students_rules(): void
    {
        $order = $this->adminOrder();
        $dues = $order->items->first()->installments->sortBy('sequence')->values();
        $record = fn (array $ids, array $data) => app(PaymentService::class)->record($this->admin, $order, $ids, $data);
        $refused = function (callable $call, string $field) {
            try {
                $call();
                $this->fail("Expected a validation error on {$field}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        };

        $refused(fn () => $record([$dues[0]->id], ['amount' => 1] + $this->cash($order, [$dues[0]->id])), 'amount');
        $refused(fn () => $record([$dues[1]->id], $this->cash($order, [$dues[1]->id])), 'installment_ids');   // the 2nd before the 1st
        $this->assertSame(0, Payment::count());   // nothing half-saved
        $this->assertSame(InstallmentStatus::Unpaid, $dues[0]->fresh()->status);

        $record([$dues[0]->id], $this->cash($order, [$dues[0]->id], 'RCPT-7'));
        $refused(fn () => $record([$dues[1]->id], $this->cash($order, [$dues[1]->id], 'RCPT-7')), 'trx_id');   // receipt used already

        $order->update(['status' => OrderStatus::Expired]);
        $refused(fn () => $record([$dues[1]->id], $this->cash($order, [$dues[1]->id], 'RCPT-8')), 'order_id');
    }

    public function test_an_admin_payment_needs_an_account_and_a_trx_id_the_students_rules_are_unchanged(): void
    {
        $order = $this->adminOrder();
        $base = ['order_id' => $order->id, 'installment_ids' => [$this->firstDue($order)->id], 'amount' => 500];
        $errors = fn (string $request, array $data) => Validator::make($data, (new $request)->rules())->errors()->keys();
        $complete = $base + ['payment_account_id' => $this->office->id, 'trx_id' => 'RCPT-1'];

        $this->assertEqualsCanonicalizing(['payment_account_id', 'trx_id'], $errors(RecordPaymentRequest::class, $base));
        $this->assertSame([], $errors(RecordPaymentRequest::class, $complete));   // an account hidden from students is fine
        $this->assertSame(['paid_at'], $errors(RecordPaymentRequest::class, $complete + ['paid_at' => now()->addDay()->toDateTimeString()]));

        // a student may still send cash without a TrxID, and only to an account shown to students
        $this->assertSame([], $errors(PaymentSubmitRequest::class, $base + ['method' => 'cash']));
        $this->assertSame(['trx_id'], $errors(PaymentSubmitRequest::class, $base + ['method' => 'mfs']));
        $this->assertSame(['payment_account_id'], $errors(PaymentSubmitRequest::class, $base + ['method' => 'cash', 'payment_account_id' => $this->office->id]));
    }

    public function test_the_students_own_payment_api_is_unchanged(): void
    {
        $order = app(CheckoutService::class)->checkout($this->student, null, $this->items(), null);
        $due = $this->firstDue($order);
        $token = $this->student->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/v1/student/payments', [
            'order_id' => $order->id, 'installment_ids' => [$due->id], 'amount' => (float) $due->amount,
            'method' => 'mfs', 'trx_id' => 'BK123456', 'sender_account' => '01812345678', 'note' => 'Sent from my bKash',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $payment = Payment::firstOrFail();
        $this->assertSame(['BK123456', 'Sent from my bKash', null], [$payment->trx_id, $payment->note, $payment->verified_by]);
        $this->assertSame(InstallmentStatus::Pending, $due->fresh()->status);   // waits for an admin, as before
    }

    // ------------------------------------------------------------------ Step 2: the New order page

    private function voucher(array $attributes = []): PaymentVoucher
    {
        return PaymentVoucher::create($attributes + ['student_id' => $this->student->id, 'code' => 'NUSRAT500', 'title' => 'Eid gift',
            'amount_type' => 'flat', 'amount' => 500, 'status' => 'active', 'expires_at' => now()->addWeek()]);
    }

    public function test_the_new_order_page_lists_what_can_be_bought(): void
    {
        $closed = $this->otherCourse();
        Batch::where('course_list_id', $closed->id)->update(['is_active' => false]);   // no batch open: can't be ordered

        $this->get(route('admin.orders.create'))->assertOk()
            ->assertSee($this->course->title)->assertSee($this->batch->name)
            ->assertDontSee($closed->title)
            ->assertSee('Who is it for?')->assertSee('No affiliate is credited.');

        // ?student= starts with them picked (a suspended student is not)
        $this->get(route('admin.orders.create', ['student' => $this->student->public_id]))->assertOk()->assertSee('Nusrat Jahan');
        $this->student->update(['status' => 'suspended']);
        $this->get(route('admin.orders.create', ['student' => $this->student->public_id]))->assertOk()->assertDontSee('Nusrat Jahan');
    }

    public function test_an_admin_order_is_saved_and_the_student_is_told_to_pay(): void
    {
        $this->post(route('admin.orders.store'), ['student_id' => $this->student->id, 'items' => $this->items(), 'note' => 'Paying at the office on Sunday'])
            ->assertRedirect()->assertSessionHas('success');

        $order = Order::firstOrFail();
        $this->assertNull($order->affiliate_attribution_id);
        $this->assertSame("Created by admin {$this->admin->name}.\nPaying at the office on Sunday", $order->note);

        $message = $this->student->notifications()->where('type', 'order_created')->sole();
        $this->assertSame('/dashboard/payments/'.$order->order_no, $message->data['url']);
        $this->assertStringContainsString($order->order_no, $message->data['body']);
        $this->assertStringContainsString('(the first payment)', $message->data['body']);   // an installment plan

        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Created by admin')->assertSee('Paying at the office on Sunday')
            ->assertDontSee('Referred by');
    }

    public function test_a_combo_with_a_voucher_is_saved_from_the_form(): void
    {
        // a browser form sends every value as text
        $other = $this->otherCourse();
        $combo = PaymentCombo::create(['title' => 'Two courses', 'slug' => 'two-courses', 'price_type' => 'percent', 'price_value' => 50, 'ends_at' => now()->addMonth(), 'is_active' => true]);
        $combo->courses()->sync([$this->course->id, $other->id]);
        $this->voucher(['amount_type' => 'percent', 'amount' => 10]);
        $items = collect([$this->course, $other])->map(fn (Course $course) => [
            'course_id' => (string) $course->id,
            'batch_id' => (string) Batch::where('course_list_id', $course->id)->value('id'),
            'payment_plan' => 'full',
        ])->all();

        $this->post(route('admin.orders.store'), ['student_id' => (string) $this->student->id, 'combo_id' => (string) $combo->id, 'items' => $items, 'voucher_code' => 'NUSRAT500'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::sole();
        $this->assertSame($combo->id, $order->payment_combo_id);
        $this->assertGreaterThan(0, (float) $order->combo_discount);
        $this->assertGreaterThan(0, (float) $order->voucher_discount);
    }

    public function test_a_free_order_opens_its_courses_without_a_pay_message(): void
    {
        $this->voucher(['amount_type' => 'percent', 'amount' => 100]);

        $this->post(route('admin.orders.store'), ['student_id' => $this->student->id, 'items' => $this->items('full'), 'voucher_code' => 'nusrat500'])
            ->assertRedirect()->assertSessionHas('success', fn ($text) => str_contains($text, 'Nothing to pay'));

        $this->assertSame(OrderStatus::Paid, Order::firstOrFail()->status);
        $this->assertSame(['courses_opened'], $this->student->notifications()->pluck('type')->all());
    }

    public function test_a_refused_order_comes_back_with_the_form_as_it_was(): void
    {
        $this->adminOrder();

        $this->from(route('admin.orders.create'))
            ->post(route('admin.orders.store'), ['student_id' => $this->student->id, 'items' => $this->items(), 'note' => 'again'])
            ->assertRedirect(route('admin.orders.create'))
            ->assertSessionHasErrors(['items' => "This student already has an order for \"{$this->course->title}\"."])
            ->assertSessionHasInput('note', 'again');
        $this->assertSame(1, Order::count());
    }

    public function test_the_student_search_finds_active_students_with_their_vouchers(): void
    {
        $this->student->forceFill(['roll' => 'CSA-24-117'])->save();
        $this->voucher();
        $this->makeStudent('Nusrat Suspended', 'ns@example.com', '01812345670', 'suspended');

        $rows = $this->getJson(route('admin.students.search', ['q' => 'nusrat']))->assertOk()->json('data');
        $this->assertSame(['Nusrat Jahan'], array_column($rows, 'name'));   // the suspended one is left out
        $this->assertSame($this->student->public_id, $rows[0]['public_id']);
        $this->assertSame([['code' => 'NUSRAT500', 'title' => 'Eid gift', 'label' => '500 Tk off']], $rows[0]['vouchers']);

        foreach (['24-117', '01812345678', 'nusrat@exa'] as $q) {
            $this->assertSame([$this->student->id], array_column($this->getJson(route('admin.students.search', ['q' => $q]))->json('data'), 'id'), $q);
        }
        $this->assertSame([], $this->getJson(route('admin.students.search', ['q' => 'n']))->json('data'));   // too short
    }

    public function test_the_vouchers_page_uses_the_student_search(): void
    {
        $this->get(route('admin.vouchers.index'))->assertOk()->assertSee('Search by name, email, phone or roll');

        $this->post(route('admin.vouchers.store'), ['student_id' => $this->student->id, 'amount_type' => 'flat', 'amount' => 300, 'expires_at' => now()->addWeek()->toDateString()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, PaymentVoucher::where('student_id', $this->student->id)->count());
    }

    // ------------------------------------------------------------------ Step 3: the Record payment page

    public function test_the_record_page_starts_with_the_student_then_their_unpaid_orders(): void
    {
        $this->get(route('admin.payments.create'))->assertOk()->assertSee('Which student?')->assertSee('Search by name, email, phone or roll');

        $unpaid = $this->adminOrder();
        $expired = $this->adminOrder(course: $this->otherCourse());
        $expired->update(['status' => OrderStatus::Expired]);

        $this->get(route('admin.payments.create', ['student' => $this->student->public_id]))->assertOk()
            ->assertSee('Which order?')->assertSee($unpaid->order_no)->assertDontSee($expired->order_no)
            ->assertSee(route('admin.payments.create', ['order' => $unpaid->order_no]), false);

        $unpaid->update(['status' => OrderStatus::Paid]);
        $this->get(route('admin.payments.create', ['student' => $this->student->public_id]))->assertOk()->assertSee('Nothing to pay');
        $this->get(route('admin.payments.create', ['student' => '01HZZZZZZZZZZZZZZZZZZZZZZZ']))->assertNotFound();
    }

    public function test_the_record_page_offers_the_orders_open_dues_and_every_account(): void
    {
        $order = $this->adminOrder();
        $dues = $order->items->first()->installments->sortBy('sequence');

        $this->get(route('admin.payments.create', ['order' => $order->order_no]))->assertOk()
            ->assertSee($this->course->title)->assertSee($dues->first()->title)->assertSee($dues->last()->title)
            ->assertSee('bKash · 01700000000')->assertSee('Office cash desk (hidden from students)')
            ->assertSee('Record and approve');

        $order->update(['status' => OrderStatus::Expired]);
        $this->get(route('admin.payments.create', ['order' => $order->order_no]))->assertOk()
            ->assertSee("Order {$order->order_no} has nothing to pay")->assertDontSee('Record and approve');
        $this->get(route('admin.payments.create', ['order' => 'CSA-0000-0000']))->assertNotFound();
    }

    public function test_a_payment_recorded_on_the_page_is_approved_and_opened(): void
    {
        $order = $this->adminOrder();
        $due = $this->firstDue($order);
        $bkash = PaymentAccount::where('provider', 'bKash')->firstOrFail();

        $this->post(route('admin.payments.store'), [
            'order_id' => $order->id, 'installment_ids' => [$due->id], 'amount' => (float) $due->amount,
            'payment_account_id' => $bkash->id, 'trx_id' => 'BK9X7Y', 'sender_account' => '01812345678', 'note' => 'Called, could not submit it',
        ])->assertRedirect()->assertSessionHas('success', 'Payment recorded and approved. Nusrat Jahan gets the invoice by email and SMS.');

        $payment = Payment::sole();
        $this->assertSame(PaymentStatus::Verified, $payment->status);
        $this->assertSame(['mfs', 'bKash', $bkash->id], [$payment->method->value, $payment->provider, $payment->payment_account_id]);   // the account's
        $this->assertSame("Recorded by admin {$this->admin->name}.\nCalled, could not submit it", $payment->note);
        $this->assertSame(InstallmentStatus::Paid, $due->fresh()->status);

        $this->get(route('admin.payments.show', $payment))->assertOk()
            ->assertSee('Note:')->assertDontSee("Student's note")->assertSee('Recorded by admin')
            ->assertSee('bKash · 01700000000 · CreativeSacademy')   // the account it went into
            ->assertSee('Verified by')->assertSee($this->admin->name);
    }

    public function test_a_refused_payment_comes_back_with_the_form_as_it_was(): void
    {
        $order = $this->adminOrder();
        $due = $this->firstDue($order);
        $page = route('admin.payments.create', ['order' => $order->order_no]);
        $base = ['order_id' => $order->id, 'installment_ids' => [$due->id], 'amount' => (float) $due->amount];

        $this->from($page)->post(route('admin.payments.store'), $base)
            ->assertRedirect($page)->assertSessionHasErrors(['payment_account_id', 'trx_id' => 'The TrxID or receipt number field is required.']);

        $this->from($page)->post(route('admin.payments.store'), ['amount' => 1, 'payment_account_id' => $this->office->id, 'trx_id' => 'RCPT-9'] + $base)
            ->assertRedirect($page)->assertSessionHasErrors('amount')->assertSessionHasInput('trx_id', 'RCPT-9');
        $this->assertSame(0, Payment::count());
    }

    // ------------------------------------------------------------------ Step 4: the ways in

    public function test_the_buttons_lead_to_the_new_pages(): void
    {
        $this->get(route('admin.orders.index'))->assertOk()->assertSee(route('admin.orders.create'), false);
        $this->get(route('admin.payments.index'))->assertOk()->assertSee(route('admin.payments.create'), false);

        // a student's page: New order with them picked; not for a suspended student
        $newOrder = route('admin.orders.create', ['student' => $this->student->public_id]);
        $this->get(route('admin.students.show', $this->student))->assertOk()->assertSee($newOrder, false);
        $this->student->update(['status' => 'suspended']);
        $this->get(route('admin.students.show', $this->student))->assertOk()->assertDontSee($newOrder, false);
        $this->student->update(['status' => 'active']);
    }
}
