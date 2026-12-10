<?php

namespace Tests\Feature\Instructor;

use App\Models\AffiliateAttribution;
use App\Models\Instructor;
use App\Models\Student;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserTypeDeviceLimitSeeder::class);
        config(['messaging.show_login_code' => true]);
        $this->app['env'] = 'local'; // the send-code answer includes the code (as on a dev machine)
    }

    public function test_an_instructor_signs_up_with_a_code_and_lands_signed_in(): void
    {
        $start = $this->postJson('/api/v1/instructor/register', [
            'name' => 'Tanvir Rahman', 'email' => 'Tanvir@Example.com', 'phone' => '01712345678',
            'password' => 'secret123', 'device_id' => str_repeat('a', 64), 'browser' => 'Chrome', 'platform' => 'Windows',
        ])->assertOk();
        $challenge = $start->json('challenge_id');
        $this->assertSame(0, Instructor::count(), 'nothing is saved before the code');

        $code = $this->postJson('/api/v1/instructor/login/send-code', ['challenge_id' => $challenge, 'channel' => 'email'])->assertOk()->json('debug_code');
        $this->assertNotNull($code, 'local test code');
        $verify = $this->postJson('/api/v1/instructor/login/verify', ['challenge_id' => $challenge, 'code' => $code])->assertOk()
            ->assertJsonPath('user_type', 'instructor');

        $instructor = Instructor::firstOrFail();
        $this->assertSame('tanvir@example.com', $instructor->email);
        $this->assertSame('active', $instructor->status->value);
        $this->assertNotNull($instructor->verified_at);
        $this->assertSame(0, Student::count());
        $this->assertSame(0, AffiliateAttribution::count());

        $token = $verify->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/instructor/me')->assertOk()
            ->assertJsonPath('user_type', 'instructor')
            ->assertJsonPath('instructor.designation', null);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/student/me')->assertForbidden();

        // the same email can't sign up twice as an instructor
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->postJson('/api/v1/instructor/register', [
            'name' => 'Other', 'email' => 'tanvir@example.com', 'phone' => '01712345679', 'password' => 'secret123', 'device_id' => str_repeat('b', 64),
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_profile_saves_designation_and_bio(): void
    {
        $instructor = Instructor::forceCreate(['name' => 'Nadia', 'email' => 'nadia@example.com', 'phone' => '01812345670', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now()]);
        $token = $instructor->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/instructor/profile', ['name' => 'Nadia Islam', 'designation' => ' Senior Laravel Developer ', 'bio' => 'Ten years building web apps.'])
            ->assertOk()->assertJsonPath('user.designation', 'Senior Laravel Developer');
        $this->assertSame('Ten years building web apps.', $instructor->fresh()->bio);

        // a request without the fields keeps them; sending them empty clears them
        $this->postJson('/api/v1/instructor/profile', ['name' => 'Nadia Islam'])->assertOk();
        $this->assertSame('Senior Laravel Developer', $instructor->fresh()->designation);
        $this->postJson('/api/v1/instructor/profile', ['name' => 'Nadia Islam', 'designation' => '', 'bio' => ''])->assertOk();
        $this->assertNull($instructor->fresh()->designation);
        $this->getJson('/api/v1/instructor/me')->assertJsonPath('instructor.bio', null);
    }
}
