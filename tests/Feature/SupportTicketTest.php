<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\TicketStatus;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Jobs\SendSupportReply;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Instructor;
use App\Models\Student;
use App\Models\SupportTicket;
use App\Services\Messaging\MessageService;
use App\Services\Support\SupportService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private Affiliate $affiliate;
    private Instructor $instructor;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();

        // each is id 1 of its own table: tickets must never mix them up
        $this->student = Student::create(['name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01812345678', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $this->affiliate = Affiliate::forceCreate(['name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345670', 'password' => 'secret123', 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->affiliate->id, 'ref_code' => 'KARIM1', 'status' => AffiliateStatus::Approved]);
        $this->instructor = Instructor::forceCreate(['name' => 'Nadia', 'email' => 'nadia@example.com', 'phone' => '01812345671', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now()]);
        $this->admin = Admin::create(['name' => 'Minhaj', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);
    }

    private function api(Student|Affiliate|Instructor $user, string $method, string $path, array $data = []): TestResponse
    {
        $type = $user->userType();
        $this->app['auth']->forgetGuards();   // tests keep the last signed-in user otherwise
        if ($method === 'GET' && $data) {
            $path .= '?'.http_build_query($data);
            $data = [];
        }

        return $this->withToken($user->createToken('t')->plainTextToken)
            ->json($method, "/api/v1/{$type}/support{$path}", $data);
    }

    private function open(Student|Affiliate|Instructor $user, array $data = []): TestResponse
    {
        return $this->api($user, 'POST', '/tickets', $data + ['subject' => 'Cannot open my class', 'message' => "The Join button does nothing.\nPlease help."]);
    }

    public function test_every_kind_of_user_opens_a_ticket_with_files(): void
    {
        foreach ([$this->student, $this->affiliate, $this->instructor] as $i => $user) {
            $res = $this->open($user, ['attachments' => [
                UploadedFile::fake()->image('screen.png', 800, 600),
                UploadedFile::fake()->create('receipt.pdf', 300, 'application/pdf'),
            ]])->assertCreated();

            $no = $res->json('data.ticket_no');
            $this->assertMatchesRegularExpression('/^TKT-\d{4}-000'.($i + 1).'$/', $no);
            $res->assertJsonPath('data.subject', 'Cannot open my class')
                ->assertJsonPath('data.status', 'open')
                ->assertJsonPath('data.status_label', 'Open')
                ->assertJsonPath('data.last_reply_by', 'user')
                ->assertJsonPath('data.unread', false)
                ->assertJsonPath('data.messages.0.from', 'user')
                ->assertJsonPath('data.messages.0.author', 'You')
                ->assertJsonPath('data.messages.0.message', "The Join button does nothing.\nPlease help.")
                ->assertJsonPath('data.messages.0.attachments.0.name', 'screen.png')
                ->assertJsonPath('data.messages.0.attachments.0.is_image', true)
                ->assertJsonPath('data.messages.0.attachments.1.name', 'receipt.pdf')
                ->assertJsonPath('data.messages.0.attachments.1.is_image', false);

            $ticket = SupportTicket::where('ticket_no', $no)->first();
            $this->assertSame($user->userType(), $ticket->user_type);
            $this->assertSame($user->id, $ticket->user_id);
            $this->assertTrue($ticket->user->is($user));
            foreach ($ticket->messages[0]->attachments as $file) {
                $this->assertStringStartsWith("support/{$ticket->id}/", $file->path);
                Storage::disk('local')->assertExists($file->path);   // private disk, never public
            }
            $this->assertStringContainsString("/api/v1/{$user->userType()}/support/attachments/", $res->json('data.messages.0.attachments.0.url'));
        }
        $this->assertSame(3, SupportTicket::count());
    }

    public function test_what_a_ticket_and_its_files_may_be(): void
    {
        $this->open($this->student, ['subject' => ''])->assertJsonValidationErrors('subject');
        $this->open($this->student, ['message' => ''])->assertJsonValidationErrors('message');
        $this->open($this->student, ['subject' => str_repeat('a', 151)])->assertJsonValidationErrors('subject');
        $this->open($this->student, ['message' => str_repeat('a', 5001)])->assertJsonValidationErrors('message');

        $four = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 4));
        $this->open($this->student, ['attachments' => $four])->assertJsonValidationErrors('attachments');

        $this->open($this->student, ['attachments' => [UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf')]])
            ->assertJsonValidationErrors('attachments.0');
        $this->open($this->student, ['attachments' => [UploadedFile::fake()->create('notes.txt', 10, 'text/plain')]])
            ->assertJsonValidationErrors('attachments.0');
        // a .png name is not enough: the content decides (a real file, so its type is read from its bytes)
        $shell = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($shell, '<?php system($_GET["c"]);');
        $this->open($this->student, ['attachments' => [new UploadedFile($shell, 'shell.png', null, null, true)]])
            ->assertJsonValidationErrors('attachments.0');

        $this->assertSame(0, SupportTicket::count());
        $this->open($this->student, ['attachments' => [UploadedFile::fake()->image('ok.webp')]])->assertCreated();
    }

    public function test_everyone_sees_only_their_own_tickets(): void
    {
        $no = $this->open($this->student)->json('data.ticket_no');

        // the affiliate and instructor are also id 1, in their own tables
        $this->api($this->affiliate, 'GET', "/tickets/{$no}")->assertNotFound();
        $this->api($this->instructor, 'POST', "/tickets/{$no}/replies", ['message' => 'hi'])->assertNotFound();
        $this->api($this->affiliate, 'POST', "/tickets/{$no}/close")->assertNotFound();
        $this->api($this->affiliate, 'GET', '/tickets')->assertOk()->assertJsonCount(0, 'data');

        $other = Student::create(['name' => 'Other', 'email' => 'other@example.com', 'phone' => '01812345679', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $this->api($other, 'GET', "/tickets/{$no}")->assertNotFound();

        // a student's token can't use the affiliate address
        $this->app['auth']->forgetGuards();
        $this->withToken($this->student->createToken('t')->plainTextToken)->getJson('/api/v1/affiliate/support/tickets')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken('')->getJson('/api/v1/student/support/tickets')->assertUnauthorized();

        $this->api($this->student, 'GET', '/tickets')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.ticket_no', $no)
            ->assertJsonPath('next_page', null)->assertJsonPath('unread', 0);
    }

    public function test_the_conversation_and_its_status(): void
    {
        $no = $this->open($this->student)->json('data.ticket_no');
        $ticket = SupportTicket::where('ticket_no', $no)->first();
        $support = app(SupportService::class);

        // an admin replies (with a file): answered, the student gets a bell message and an email
        $this->travel(1)->minutes();
        $support->reply($ticket, $this->admin, 'Please clear your browser cache and try again.', [UploadedFile::fake()->image('steps.png')]);
        $this->assertSame(TicketStatus::Answered, $ticket->fresh()->status);
        Queue::assertPushed(SendSupportReply::class, fn ($job) => $job->ticketId === $ticket->id);
        $bell = $this->student->notifications()->where('type', 'support_replied')->first();
        $this->assertSame('New reply to your support ticket', $bell->data['title']);
        $this->assertSame("{$no}: Cannot open my class", $bell->data['body']);
        $this->assertSame("/dashboard/support/{$no}", $bell->data['url']);

        // the list says there's a new reply, until the student opens the ticket
        $this->api($this->student, 'GET', '/tickets')->assertJsonPath('data.0.unread', true)->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.status', 'answered')->assertJsonPath('data.0.last_reply_by', 'admin');
        $this->travel(1)->minutes();
        $this->api($this->student, 'GET', "/tickets/{$no}")->assertOk()
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.from', 'admin')
            ->assertJsonPath('data.messages.1.author', 'Minhaj')
            ->assertJsonPath('data.messages.1.attachments.0.name', 'steps.png');
        $this->api($this->student, 'GET', '/tickets')->assertJsonPath('data.0.unread', false)->assertJsonPath('unread', 0);

        // the student answers: open again (waiting for an admin)
        $this->api($this->student, 'POST', "/tickets/{$no}/replies", ['message' => 'It works now, thanks!'])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonCount(3, 'data.messages');
        $this->assertTrue($ticket->fresh()->unreadByAdmin());
        $support->markRead($ticket->fresh(), byAdmin: true);
        $this->assertFalse($ticket->fresh()->unreadByAdmin());

        // closed is final: no more replies from anyone
        $this->api($this->student, 'POST', "/tickets/{$no}/close")->assertOk()
            ->assertJsonPath('data.status', 'closed')->assertJsonPath('data.status_label', 'Closed');
        $this->assertNull($ticket->fresh()->closed_by);   // the student closed it
        $this->assertNotNull($ticket->fresh()->closed_at);
        $this->api($this->student, 'POST', "/tickets/{$no}/replies", ['message' => 'one more thing'])
            ->assertJsonValidationErrors(['message' => 'This ticket is closed. Please open a new ticket.']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $support->reply($ticket->fresh(), $this->admin, 'late answer');
    }

    public function test_an_admin_closes_and_affiliates_and_instructors_hear_in_their_panel(): void
    {
        $support = app(SupportService::class);

        foreach ([$this->affiliate, $this->instructor] as $user) {
            $no = $this->open($user)->json('data.ticket_no');
            $ticket = SupportTicket::where('ticket_no', $no)->first();

            $support->reply($ticket, $this->admin, 'Done.');
            $bell = $user->notifications()->where('type', 'support_replied')->first();
            $this->assertSame("/support/{$no}", $bell->data['url']);

            $support->close($ticket->fresh(), $this->admin);
            $this->assertSame($this->admin->id, $ticket->fresh()->closed_by);
            $this->api($user, 'GET', '/tickets', ['status' => 'closed'])->assertJsonCount(1, 'data');
            $this->api($user, 'GET', '/tickets', ['status' => 'open'])->assertJsonCount(0, 'data');
        }
        Queue::assertPushed(SendSupportReply::class, 2);
        $this->assertSame(0, $this->student->notifications()->count());
    }

    public function test_files_open_only_for_their_owner(): void
    {
        $res = $this->open($this->student, ['attachments' => [UploadedFile::fake()->image('screen.png'), UploadedFile::fake()->create('a.pdf', 20, 'application/pdf')]]);
        [$image, $pdf] = $res->json('data.messages.0.attachments');
        $path = fn ($a) => '/attachments/'.$a['id'];

        $this->api($this->student, 'GET', $path($image))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $this->api($this->student, 'GET', $path($image))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->api($this->student, 'GET', $path($pdf))->headers->get('Content-Disposition'));

        $this->api($this->affiliate, 'GET', $path($image))->assertNotFound();   // also id 1, other table
        $this->api($this->student, 'GET', '/attachments/999')->assertNotFound();

        // an admin's file on the student's ticket opens for the student
        $ticket = SupportTicket::first();
        $reply = app(SupportService::class)->reply($ticket, $this->admin, 'See this.', [UploadedFile::fake()->image('answer.jpg')]);
        $this->api($this->student, 'GET', '/attachments/'.$reply->attachments[0]->id)->assertOk();
    }

    public function test_five_new_tickets_an_hour(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->open($this->student, ['subject' => ''])->assertUnprocessable();   // refused attempts don't count
        }
        for ($i = 0; $i < 5; $i++) {
            $this->open($this->student)->assertCreated();
        }
        $this->open($this->student)->assertStatus(429)->assertJsonPath('message', 'You can open up to 5 tickets an hour. Please try again a little later.');
        $this->open($this->affiliate)->assertCreated();   // a different account (same id, other type) isn't blocked

        $no = SupportTicket::where('user_type', 'student')->value('ticket_no');
        $this->api($this->student, 'POST', "/tickets/{$no}/replies", ['message' => 'still here'])->assertCreated();   // replies aren't limited by it

        $this->travel(61)->minutes();
        $this->open($this->student)->assertCreated();
    }

    public function test_the_reply_email(): void
    {
        config(['mail.default' => 'array', 'sites.website' => 'https://creative-s-academy.com', 'sites.affiliate' => 'https://affiliate.creative-s-academy.com']);
        $support = app(SupportService::class);

        $no = $this->open($this->student)->json('data.ticket_no');
        $ticket = SupportTicket::where('ticket_no', $no)->first();
        $support->reply($ticket, $this->admin, "Line one\nLine <b>two</b>", [UploadedFile::fake()->image('a.png')]);
        (new SendSupportReply($ticket->id))->handle(app(MessageService::class));

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $email = $sent[0]->getOriginalMessage();
        $this->assertSame('rahim@example.com', $email->getTo()[0]->getAddress());
        $this->assertSame("Re: Cannot open my class [{$no}]", $email->getSubject());
        $html = $email->getHtmlBody();
        $this->assertStringContainsString("https://creative-s-academy.com/dashboard/support/{$no}", $html);
        $this->assertStringContainsString('Line <b>two</b>', html_entity_decode($html));
        $this->assertStringNotContainsString('Line <b>two</b>', $html);   // escaped, not run as HTML
        $this->assertStringContainsString('A file is attached to the reply.', $html);

        // an affiliate's link goes to their panel
        $no2 = $this->open($this->affiliate)->json('data.ticket_no');
        $this->assertSame("https://affiliate.creative-s-academy.com/support/{$no2}", SupportService::userUrl(SupportTicket::where('ticket_no', $no2)->first()));
    }

    // ------------------------------------------------------------------ admin panel

    private function signInAdmin(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->withoutVite();
        $this->actingAs($this->admin, 'web');
    }

    public function test_admin_list_filters_and_search(): void
    {
        $student = $this->open($this->student, ['subject' => 'Payment not showing'])->json('data.ticket_no');
        $affiliate = $this->open($this->affiliate, ['subject' => 'Commission question'])->json('data.ticket_no');
        $instructor = $this->open($this->instructor, ['subject' => 'Cannot upload video'])->json('data.ticket_no');
        app(SupportService::class)->reply(SupportTicket::where('ticket_no', $affiliate)->first(), $this->admin, 'Answered.');
        $this->signInAdmin();

        $this->get(route('admin.dashboard'))->assertSee(route('admin.support.index'), false);   // sidebar
        $this->get(route('admin.support.index'))->assertOk()
            ->assertSee([$student, $affiliate, $instructor])
            ->assertSee(['Payment not showing', 'Rahim', 'Karim', 'Nadia', 'Affiliate', 'Instructor'])
            ->assertSee('title="Not read yet"', false);

        $only = function (array $query, string $shown) use ($student, $affiliate, $instructor) {
            $res = $this->get(route('admin.support.index', $query))->assertOk()->assertSee($shown);
            foreach (array_diff([$student, $affiliate, $instructor], [$shown]) as $hidden) {
                $res->assertDontSee($hidden);
            }
        };
        $only(['status' => 'answered'], $affiliate);
        $only(['who' => 'instructor'], $instructor);
        $only(['q' => 'payment not'], $student);          // subject
        $only(['q' => 'karim@example'], $affiliate);      // email
        $only(['q' => '01812345671'], $instructor);       // phone
        $only(['q' => 'Rahim'], $student);                // name
        $only(['q' => $instructor], $instructor);         // ticket number
        $this->get(route('admin.support.index', ['q' => 'nothing like this']))->assertSee('No ticket matches your filter');
    }

    public function test_admin_reads_replies_with_a_file_and_closes(): void
    {
        $no = $this->open($this->student, ['attachments' => [UploadedFile::fake()->image('screen.png')]])->json('data.ticket_no');
        $ticket = SupportTicket::where('ticket_no', $no)->first();
        $this->signInAdmin();
        $this->assertTrue($ticket->unreadByAdmin());

        $this->assertSame(url('/support/'.$no), route('admin.support.show', $ticket));
        $file = $ticket->messages[0]->attachments[0];
        $this->get(route('admin.support.show', $ticket))->assertOk()
            ->assertSee(['Cannot open my class', 'The Join button does nothing.', 'Rahim', 'rahim@example.com', 'Send reply', 'Close ticket'])
            ->assertSee(route('admin.support.attachment', $file), false)
            ->assertSee(route('admin.students.show', $this->student), false);
        $this->assertFalse($ticket->fresh()->unreadByAdmin());   // opened = read

        $this->get(route('admin.support.attachment', $file))->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->post(route('admin.support.reply', $ticket), ['message' => ''])->assertSessionHasErrors('message');
        $this->post(route('admin.support.reply', $ticket), ['message' => 'Try again now.', 'attachments' => [UploadedFile::fake()->create('guide.pdf', 50, 'application/pdf')]])
            ->assertRedirect(route('admin.support.show', $ticket))
            ->assertSessionHas('success', 'Reply sent. Rahim gets a notification and an email.');
        $ticket->refresh();
        $this->assertSame(TicketStatus::Answered, $ticket->status);
        $reply = $ticket->messages->last();
        $this->assertSame($this->admin->id, $reply->admin_id);
        $this->assertSame('guide.pdf', $reply->attachments[0]->original_name);
        Queue::assertPushed(SendSupportReply::class);
        $this->assertSame(1, $this->student->notifications()->where('type', 'support_replied')->count());
        $this->assertStringStartsWith('attachment', $this->get(route('admin.support.attachment', $reply->attachments[0]))->headers->get('Content-Disposition'));

        $this->post(route('admin.support.close', $ticket))->assertSessionHas('success', "Ticket {$no} is closed.");
        $this->assertSame($this->admin->id, $ticket->fresh()->closed_by);
        $this->get(route('admin.support.show', $ticket))->assertOk()
            ->assertSee('Closed on')->assertSee('No more replies can be added.')
            ->assertDontSee('Send reply')->assertDontSee('Close ticket');
        $this->post(route('admin.support.reply', $ticket), ['message' => 'late'])->assertSessionHasErrors('message');
        $this->get('/support/TKT-0000-0000')->assertNotFound();
    }

    public function test_admin_page_links_affiliates_and_instructors_to_their_list(): void
    {
        $no = $this->open($this->affiliate)->json('data.ticket_no');
        $this->signInAdmin();
        $this->get(route('admin.support.show', SupportTicket::where('ticket_no', $no)->first()))->assertOk()
            ->assertSee(route('admin.affiliates.index', ['q' => 'karim@example.com']), false)
            ->assertSee('Karim');
    }
}
