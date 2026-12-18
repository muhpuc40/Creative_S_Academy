<?php

namespace Tests\Feature;

use App\Enums\MessageChannel;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Jobs\SendCertificate;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Student;
use App\Services\Certificate\CertificateService;
use App\Services\Checkout\CheckoutService;
use App\Services\Enrollment\CourseMap;
use App\Services\Enrollment\ProgressService;
use App\Services\Messaging\MessageService;
use App\Services\Payment\PaymentService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        $this->student = Student::create(['name' => 'Rahim Uddin', 'email' => 'rahim.uddin@example.com', 'phone' => '01812345678', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
    }

    /** Orders the course (full or installment plan) and returns the order. */
    private function order(string $slug, string $plan): Order
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        return app(CheckoutService::class)->checkout($this->student, null, [
            ['course_id' => $course->id, 'batch_id' => Batch::where('course_list_id', $course->id)->value('id'), 'payment_plan' => $plan],
        ], null);
    }

    /** Pays the due with this sequence number (an admin verifies it). */
    private function pay(Order $order, int $sequence): void
    {
        $due = $order->fresh(['items.installments'])->items->first()->installments->firstWhere('sequence', $sequence);
        $payment = app(PaymentService::class)->submit($this->student, $order->id, [$due->id], [
            'amount' => (float) $due->amount, 'method' => 'mfs', 'trx_id' => 'TRX'.$order->id.$sequence,
            'payment_account_id' => PaymentAccount::where('method', 'mfs')->value('id'), 'sender_account' => '01812345678',
        ]);
        app(PaymentService::class)->verify(Admin::firstOrFail(), $payment);
    }

    private function enrollment(Order $order): Enrollment
    {
        return Enrollment::where('order_item_id', $order->items->first()->id)->firstOrFail();
    }

    /** Marks every counted item of the course done, the way the classroom does. */
    private function finish(Enrollment $enrollment): Enrollment
    {
        $map = CourseMap::for($enrollment);
        foreach ($map->items() as $item) {
            app(ProgressService::class)->complete($enrollment, $item, 'marked', $map);
        }

        return $enrollment->fresh();
    }

    public function test_a_paid_course_gets_its_certificate_the_moment_it_is_completed(): void
    {
        $order = $this->order('graphic-design', 'full');
        $this->pay($order, 1);
        $enrollment = $this->enrollment($order);
        $this->assertNull($enrollment->certificate, 'enrolled is not completed');

        $enrollment = $this->finish($enrollment);
        $this->assertEquals(100, (float) $enrollment->progress_percent);

        $certificate = $enrollment->certificate;
        $this->assertNotNull($certificate);
        $this->assertMatchesRegularExpression('/^'.Certificate::NUMBER_PREFIX.'-\d{4}-0001$/', $certificate->certificate_no);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{20}$/', $certificate->token);
        $this->assertSame($this->student->id, $certificate->student_id);
        $this->assertSame($enrollment->course_list_id, $certificate->course_list_id);
        $this->assertSame($enrollment->batch_list_id, $certificate->batch_list_id);
        $this->assertSame([
            'name' => 'Rahim Uddin',
            'course' => 'Graphic Design',
            'batch' => 'GD-1',
            'completed_on' => $enrollment->completed_at->toDateString(),
        ], $certificate->data);
        $this->assertNotNull($certificate->issued_at);
    }

    public function test_a_completed_course_with_a_due_left_waits_for_the_last_payment(): void
    {
        $order = $this->order('full-stack-web-development', 'installment');
        $this->pay($order, 1);   // admission: the demo's 2nd due locks no module, so the course can be finished
        $enrollment = $this->finish($this->enrollment($order));

        $this->assertNotNull($enrollment->completed_at);
        $this->assertFalse(app(CertificateService::class)->isEligible($enrollment));
        $this->assertSame(0, Certificate::count());

        $this->pay($order, 2);   // the last due: issued now
        $certificate = $enrollment->fresh()->certificate;
        $this->assertNotNull($certificate);
        $this->assertSame('Full Stack Web Development', $certificate->data['course']);
        $this->assertSame($enrollment->completed_at->toDateString(), $certificate->data['completed_on']);
    }

    public function test_items_the_admin_excused_count_as_done(): void
    {
        $order = $this->order('graphic-design', 'full');
        $this->pay($order, 1);
        $enrollment = $this->enrollment($order);

        // the student did the first item, the admin excused the rest
        $items = CourseMap::for($enrollment)->items()->values();
        foreach ($items->slice(1) as $item) {
            app(ProgressService::class)->excuse($enrollment, $item, Admin::firstOrFail());
        }
        $this->assertNull($enrollment->fresh()->certificate);

        app(ProgressService::class)->complete($enrollment->fresh(), $items->first(), 'marked');
        $this->assertNotNull($enrollment->fresh()->certificate);
    }

    public function test_one_certificate_that_never_changes_or_disappears(): void
    {
        $order = $this->order('graphic-design', 'full');
        $this->pay($order, 1);
        $enrollment = $this->finish($this->enrollment($order));
        $certificate = $enrollment->certificate;

        // again: the same certificate, not a second one
        $this->assertTrue(app(CertificateService::class)->issueFor($enrollment)->is($certificate));
        app(ProgressService::class)->recalculate($enrollment);
        $this->assertSame(1, Certificate::count());

        // the name is locked once issued
        $this->student->update(['name' => 'Someone Else']);
        Course::where('slug', 'graphic-design')->update(['title' => 'Renamed course']);
        $this->assertSame('Rahim Uddin', $certificate->fresh()->data['name']);
        $this->assertSame('Graphic Design', $certificate->fresh()->data['course']);

        // an item marked undone again: the course stays completed and the certificate stays
        $item = CourseMap::for($enrollment)->items()->first();
        app(ProgressService::class)->excuse($enrollment, $item, Admin::firstOrFail());
        app(ProgressService::class)->unexcuse($enrollment, $item);
        $this->assertNotNull($enrollment->fresh()->completed_at);
        $this->assertTrue($enrollment->fresh()->certificate->is($certificate));
        $this->assertSame(1, Certificate::count());
    }

    public function test_a_cancelled_course_gets_no_certificate(): void
    {
        $order = $this->order('graphic-design', 'full');
        $this->pay($order, 1);
        $enrollment = $this->enrollment($order);
        $order->items->first()->update(['status' => 'cancelled']);

        $enrollment = $this->finish($enrollment);

        $this->assertNotNull($enrollment->completed_at);
        $this->assertNull($enrollment->certificate);
    }

    /** A Graphic Design certificate for the test student. */
    private function certificate(): Certificate
    {
        $order = $this->order('graphic-design', 'full');
        $this->pay($order, 1);

        return $this->finish($this->enrollment($order))->certificate;
    }

    public function test_a_new_certificate_rings_the_bell_and_is_emailed_and_texted_in_the_background(): void
    {
        Queue::fake();
        $certificate = $this->certificate();

        Queue::assertPushed(SendCertificate::class, 2);
        Queue::assertPushed(SendCertificate::class, fn ($job) => $job->certificateId === $certificate->id && $job->channel === 'email');
        Queue::assertPushed(SendCertificate::class, fn ($job) => $job->certificateId === $certificate->id && $job->channel === 'sms');

        $bell = $this->student->notifications()->where('type', 'certificate_issued')->get();
        $this->assertCount(1, $bell);
        $this->assertSame('Your certificate is ready', $bell[0]->data['title']);
        $this->assertStringContainsString('Graphic Design', $bell[0]->data['body']);
        $this->assertSame('/dashboard/certificates', $bell[0]->data['url']);

        // asking again sends nothing new
        app(CertificateService::class)->issueFor($certificate->enrollment);
        Queue::assertPushed(SendCertificate::class, 2);
        $this->assertSame(1, $this->student->notifications()->where('type', 'certificate_issued')->count());
    }

    public function test_the_email_carries_the_pdf_and_the_sms_the_link(): void
    {
        Queue::fake();   // run the jobs by hand below
        config(['mail.default' => 'array']);
        $certificate = $this->certificate();

        (new SendCertificate($certificate->id, 'email'))->handle(app(CertificateService::class), app(MessageService::class));
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $email = $sent[0]->getOriginalMessage();
        $this->assertSame('rahim.uddin@example.com', $email->getTo()[0]->getAddress());
        $this->assertSame('Your certificate for Graphic Design - Creative S Academy', $email->getSubject());
        $html = $email->getHtmlBody();
        $this->assertStringContainsString($certificate->url(), $html);
        $this->assertStringContainsString($certificate->certificate_no, $html);
        $this->assertStringNotContainsString('If you did not request this', $html);
        $attachment = $email->getAttachments()[0];
        $this->assertSame('Certificate-'.$certificate->certificate_no.'.pdf', $attachment->getFilename());
        $this->assertStringStartsWith('%PDF', $attachment->getBody());
        $this->assertNotNull($certificate->fresh()->emailed_at);

        $this->mock(MessageService::class)->shouldReceive('send')->once()->withArgs(function ($channel, $to, $template, $data) use ($certificate) {
            $text = trim(view('messages.certificate.sms', $data)->render());
            $this->assertSame("Creative S Academy: Congratulations! Your course certificate is ready: {$certificate->url()}", $text);
            $this->assertLessThanOrEqual(160, strlen(str_replace('http://localhost/certificate/', 'https://certificate.creative-s-academy.com/', $text)));

            return $channel === MessageChannel::Sms && $to === '01812345678' && $template === 'certificate';
        });
        (new SendCertificate($certificate->id, 'sms'))->handle(app(CertificateService::class), app(MessageService::class));
        $this->assertNotNull($certificate->fresh()->sms_sent_at);
    }

    public function test_the_public_api_gives_the_certificate_and_its_pdf(): void
    {
        Queue::fake();
        $certificate = $this->certificate();

        // links: the page is on the website, the PDF comes from this API
        $this->assertSame(config('sites.website').'/certificate/'.$certificate->token, $certificate->url());
        $this->assertSame(url('/api/v1/certificates/'.$certificate->token.'/download'), $certificate->downloadUrl());

        $res = $this->getJson('/api/v1/certificates/'.$certificate->token)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertJsonPath('data.certificate_no', $certificate->certificate_no)
            ->assertJsonPath('data.name', 'Rahim Uddin')
            ->assertJsonPath('data.course', 'Graphic Design')
            ->assertJsonPath('data.batch', 'GD-1')
            ->assertJsonPath('data.completed_on', $certificate->data['completed_on'])
            ->assertJsonPath('data.issued_on', $certificate->issued_at->copy()->timezone(config('app.timezone'))->toDateString())
            ->assertJsonPath('data.issuer', 'Creative S Academy')
            ->assertJsonPath('data.url', $certificate->url())
            ->assertJsonPath('data.download_url', $certificate->downloadUrl());
        $this->assertSame(['certificate_no', 'name', 'course', 'batch', 'completed_on', 'issued_on', 'issuer', 'url', 'download_url', 'html'], array_keys($res->json('data')));

        $html = $res->json('data.html');
        $this->assertStringContainsString('<style>', $html);
        $this->assertStringContainsString('class="cert"', $html);
        $this->assertStringContainsString('Rahim Uddin', $html);
        $this->assertStringContainsString($certificate->certificate_no, $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);   // QR and logo
        $this->assertMatchesRegularExpression('/<img src="data:image\/png;base64,[^"]+" alt="" class="watermark">/', $html);   // public\watermark.png
        $this->assertStringNotContainsString('@font-face', $html);                 // the website sets the font
        $this->assertStringNotContainsString('01812345678', $res->getContent());
        $this->assertStringNotContainsString('rahim.uddin@example.com', $res->getContent());

        // the QR code opens the website's page
        preg_match('/<img src="(data:image\/svg\+xml;base64,[^"]+)" alt="QR code"/', $html, $qr);
        $this->assertNotEmpty($qr);

        $pdf = $this->get($certificate->downloadUrl());
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('Certificate-'.$certificate->certificate_no.'.pdf', $pdf->headers->get('Content-Disposition'));

        $this->getJson('/api/v1/certificates/'.str_repeat('a', 20))->assertNotFound();   // unknown token
        $this->getJson('/api/v1/certificates/'.strtoupper($certificate->token))->assertNotFound();
        $this->getJson('/api/v1/certificates/'.$certificate->id)->assertNotFound();
        $this->get('/api/v1/certificates/'.str_repeat('a', 20).'/download')->assertNotFound();

        // a corrected name shows at once
        app(CertificateService::class)->rename($certificate, 'Md. Rahim Uddin');
        $this->getJson('/api/v1/certificates/'.$certificate->token)->assertJsonPath('data.name', 'Md. Rahim Uddin');
    }

    public function test_links_use_the_website_address(): void
    {
        Queue::fake();
        $certificate = $this->certificate();
        config(['sites.website' => 'https://creative-s-academy.com']);

        $this->assertSame('https://creative-s-academy.com/certificate/'.$certificate->token, $certificate->url());
        $this->get('/certificate/'.$certificate->token)->assertNotFound();   // no page on Laravel itself
    }

    private function signInAdmin(): Admin
    {
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->withoutVite();
        $admin = Admin::firstOrFail();
        $this->actingAs($admin, 'web');

        return $admin;
    }

    public function test_admin_lists_finds_and_opens_certificates(): void
    {
        Queue::fake();
        $certificate = $this->certificate();
        $this->signInAdmin();

        $this->get(route('admin.certificates.index'))->assertOk()
            ->assertSee($certificate->certificate_no)
            ->assertSee('Rahim Uddin')
            ->assertSee('Graphic Design')
            ->assertSee(route('admin.certificates.show', $certificate), false)
            ->assertSee(route('admin.certificates.resend', $certificate->id), false);

        foreach ([Certificate::NUMBER_PREFIX.'-', 'rahim', 'rahim.uddin@example', '0181234'] as $term) {
            $this->get(route('admin.certificates.index', ['q' => $term]))->assertOk()->assertSee($certificate->certificate_no);
        }
        $this->get(route('admin.certificates.index', ['q' => 'nobody']))->assertOk()
            ->assertDontSee($certificate->certificate_no)->assertSee('No certificate matches your filter');
        $this->get(route('admin.certificates.index', ['course' => $certificate->course_list_id]))->assertOk()->assertSee($certificate->certificate_no);
        $other = Course::where('slug', 'full-stack-web-development')->value('id');
        $this->get(route('admin.certificates.index', ['course' => $other]))->assertOk()->assertDontSee($certificate->certificate_no);

        $this->assertSame(url('/certificates/'.$certificate->certificate_no), route('admin.certificates.show', $certificate));
        $this->get(route('admin.certificates.show', $certificate))->assertOk()
            ->assertSee($certificate->certificate_no)
            ->assertSee('Correct the name')
            ->assertSee($certificate->url(), false)
            ->assertSee($certificate->downloadUrl(), false)
            ->assertSee('class="cert"', false)                                       // the certificate itself
            ->assertSee(route('admin.enrollments.show', $certificate->enrollment_id), false)
            ->assertSee(route('admin.certificates.reject', $certificate->id), false);   // Reject, beside Resend
        $this->get('/certificates/'.Certificate::NUMBER_PREFIX.'-0000-0000')->assertNotFound();

        // the student's page links to it, and so does the enrollment page
        $this->get(route('admin.students.show', $this->student))->assertOk()->assertSee(route('admin.certificates.show', $certificate), false);
        $this->get(route('admin.enrollments.show', $certificate->enrollment_id))->assertOk()
            ->assertSee($certificate->certificate_no)->assertSee('Open certificate')
            ->assertDontSee(route('admin.certificates.reject', $certificate->id), false);   // only on the certificate page

        $this->get(route('admin.dashboard'))->assertSee(route('admin.certificates.index'), false);   // in the sidebar
    }

    public function test_admin_resends_by_the_chosen_channel_and_fixes_the_name(): void
    {
        Queue::fake();
        $certificate = $this->certificate();
        $this->signInAdmin();
        Queue::assertPushed(SendCertificate::class, 2);

        $this->post(route('admin.certificates.resend', $certificate->id), ['channel' => 'sms'])
            ->assertSessionHas('success', "Certificate {$certificate->certificate_no} is being sent again by SMS.");
        Queue::assertPushed(SendCertificate::class, 3);
        $this->post(route('admin.certificates.resend', $certificate->id), ['channel' => 'both']);
        Queue::assertPushed(SendCertificate::class, 5);
        $this->post(route('admin.certificates.resend', $certificate->id), ['channel' => 'fax'])->assertSessionHasErrors('channel');
        Queue::assertPushed(SendCertificate::class, 5);

        $this->patch(route('admin.certificates.rename', $certificate->id), ['name' => '  Md. Rahim Uddin '])->assertSessionHas('success');
        $fresh = $certificate->fresh();
        $this->assertSame('Md. Rahim Uddin', $fresh->data['name']);
        $this->assertSame($certificate->certificate_no, $fresh->certificate_no);
        $this->assertSame($certificate->token, $fresh->token);
        $this->assertSame('Graphic Design', $fresh->data['course']);
        $this->getJson('/api/v1/certificates/'.$certificate->token)->assertJsonPath('data.name', 'Md. Rahim Uddin');
        Queue::assertPushed(SendCertificate::class, 5);   // fixing the name sends nothing by itself

        $this->patch(route('admin.certificates.rename', $certificate->id), ['name' => ''])->assertSessionHasErrors('name');
        $this->assertSame('Md. Rahim Uddin', $certificate->fresh()->data['name']);
    }

    public function test_the_enrollment_page_says_why_there_is_no_certificate_yet(): void
    {
        Queue::fake();
        $order = $this->order('full-stack-web-development', 'installment');
        $this->pay($order, 1);
        $enrollment = $this->enrollment($order);
        $this->signInAdmin();

        $this->get(route('admin.enrollments.show', $enrollment))->assertOk()
            ->assertSee('Not issued yet. Issued once the course is completed (progress 0%).');

        $enrollment = $this->finish($enrollment);
        $due = (float) $order->fresh(['items.installments'])->items->first()->installments->firstWhere('sequence', 2)->amount;
        $this->get(route('admin.enrollments.show', $enrollment))->assertOk()
            ->assertSee('Not issued yet. Completed. Issued once the remaining Tk '.number_format($due).' is paid.');

        $order->items->first()->update(['status' => 'cancelled']);
        $this->get(route('admin.enrollments.show', $enrollment))->assertOk()
            ->assertSee('The course was cancelled or refunded.');
    }

    public function test_admin_rejects_a_certificate_and_it_stops_working_until_restored(): void
    {
        Queue::fake();
        $certificate = $this->certificate();
        $admin = $this->signInAdmin();
        $api = '/api/v1/certificates/'.$certificate->token;

        // a reason is required
        $this->post(route('admin.certificates.reject', $certificate->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertFalse($certificate->fresh()->isRejected());

        $this->post(route('admin.certificates.reject', $certificate->id), ['reason' => '  Issued by mistake. '])
            ->assertSessionHas('success', "Certificate {$certificate->certificate_no} is rejected. Its page and PDF no longer open.");
        $rejected = $certificate->fresh();
        $this->assertSame('Issued by mistake.', $rejected->reject_reason);
        $this->assertNotNull($rejected->rejected_at);
        $this->assertSame($admin->id, $rejected->rejected_by);
        $this->assertTrue($rejected->rejectedBy->is($admin));

        // the website's page and the PDF: gone
        $this->getJson($api)->assertNotFound();
        $this->get($certificate->downloadUrl())->assertNotFound();

        // not sent, not replaced by a new one, not rejected twice
        $this->post(route('admin.certificates.resend', $certificate->id), ['channel' => 'both'])->assertSessionHasErrors('channel');
        Queue::assertPushed(SendCertificate::class, 2);   // only the two from issuing
        $this->assertTrue(app(CertificateService::class)->issueFor($certificate->enrollment)->is($certificate));
        $this->assertSame(1, Certificate::count());
        $this->post(route('admin.certificates.reject', $certificate->id), ['reason' => 'again'])->assertSessionHasErrors('reason');
        $this->assertSame('Issued by mistake.', $certificate->fresh()->reject_reason);

        // a job queued before the rejection sends nothing
        config(['mail.default' => 'array']);
        (new SendCertificate($certificate->id, 'email'))->handle(app(CertificateService::class), app(MessageService::class));
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $this->assertNull($certificate->fresh()->emailed_at);

        // admin pages say so
        $this->get(route('admin.certificates.show', $certificate))->assertOk()
            ->assertSee('Rejected')->assertSee('Issued by mistake.')->assertSee($admin->name)
            ->assertSee(route('admin.certificates.restore', $certificate->id), false)
            ->assertDontSee($certificate->downloadUrl(), false)                       // no Download / Public page / Resend
            ->assertDontSee(route('admin.certificates.resend', $certificate->id), false)
            ->assertDontSee('Confirm reject');                                          // no Reject (Restore uses the same address)
        $this->get(route('admin.certificates.index', ['status' => 'rejected']))->assertOk()->assertSee($certificate->certificate_no);
        $this->get(route('admin.certificates.index', ['status' => 'valid']))->assertOk()->assertDontSee($certificate->certificate_no);
        $this->get(route('admin.enrollments.show', $certificate->enrollment_id))->assertOk()->assertSee('Issued by mistake.')
            ->assertDontSee('Restore');   // Restore only on the certificate page, where Reject was
        $this->get(route('admin.students.show', $this->student))->assertOk()->assertSee('Rejected');

        // restore: the same certificate works again
        $this->delete(route('admin.certificates.restore', $certificate->id))
            ->assertSessionHas('success', "Certificate {$certificate->certificate_no} is restored. Its page and PDF open again.");
        $restored = $certificate->fresh();
        $this->assertNull($restored->reject_reason);
        $this->assertNull($restored->rejected_at);
        $this->assertNull($restored->rejected_by);
        $this->getJson($api)->assertOk()->assertJsonPath('data.certificate_no', $certificate->certificate_no);
        $this->get($certificate->downloadUrl())->assertOk();
        $this->get(route('admin.certificates.index', ['status' => 'valid']))->assertSee($certificate->certificate_no);
    }

    public function test_the_student_lists_their_own_valid_certificates(): void
    {
        Queue::fake();
        $graphic = $this->certificate();   // Graphic Design
        $order = $this->order('full-stack-web-development', 'full');
        $this->pay($order, 1);
        $this->travel(1)->minutes();
        $fullStack = $this->finish($this->enrollment($order))->certificate;

        // someone else's certificate never shows
        $other = Student::create(['name' => 'Other', 'email' => 'other@example.com', 'phone' => '01812345679', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $this->student = $other;
        $theirs = $this->certificate();
        $rahim = Student::where('email', 'rahim.uddin@example.com')->first();

        $this->app['auth']->forgetGuards();
        $res = $this->withToken($rahim->createToken('t')->plainTextToken)->getJson('/api/v1/student/certificates')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.certificate_no', $fullStack->certificate_no)   // newest first
            ->assertJsonPath('data.0.course', 'Full Stack Web Development')
            ->assertJsonPath('data.1.certificate_no', $graphic->certificate_no)
            ->assertJsonPath('data.1.course', 'Graphic Design')
            ->assertJsonPath('data.1.batch', 'GD-1')
            ->assertJsonPath('data.1.completed_on', $graphic->data['completed_on'])
            ->assertJsonPath('data.1.url', $graphic->url());
        $this->assertSame(['certificate_no', 'course', 'batch', 'completed_on', 'issued_on', 'url', 'html'], array_keys($res->json('data.0')));
        $this->assertStringContainsString('class="cert"', $res->json('data.0.html'));
        $this->assertStringNotContainsString($theirs->certificate_no, $res->getContent());

        // a rejected one is left out
        app(CertificateService::class)->reject($fullStack, Admin::firstOrFail(), 'Mistake.');
        $this->app['auth']->forgetGuards();
        $this->withToken($rahim->createToken('t')->plainTextToken)->getJson('/api/v1/student/certificates')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.certificate_no', $graphic->certificate_no);

        $this->app['auth']->forgetGuards();
        $this->withToken('')->getJson('/api/v1/student/certificates')->assertUnauthorized();
    }
}
