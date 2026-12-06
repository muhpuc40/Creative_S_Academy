<?php

namespace Tests\Feature\Affiliate;

use App\Enums\AffiliateStatus;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\PersonalAccessToken;
use App\Models\UserDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private Affiliate $affiliate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->affiliate = Affiliate::forceCreate(['name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345670', 'password' => 'secret123', 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->affiliate->id, 'ref_code' => 'KARIM1', 'status' => AffiliateStatus::Approved]);
    }

    /** A signed-in device: its token and its user_devices row. */
    private function device(string $id, ?string $ip = '127.0.0.1'): string
    {
        $token = $this->affiliate->createToken($id);
        UserDevice::create(['user_type' => 'affiliate', 'user_id' => $this->affiliate->id, 'token_id' => $token->accessToken->id,
            'device_id' => $id, 'browser' => 'Chrome', 'platform' => 'Windows', 'ip_address' => $ip, 'last_used_at' => now()]);

        return $token->plainTextToken;
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_profile_name_and_photo(): void
    {
        Storage::fake('public');
        $token = $this->device('laptop');

        $this->as($token)->post('/api/v1/affiliate/profile', ['name' => '  Karim Uddin ', 'avatar' => UploadedFile::fake()->image('me.png', 200, 200), 'email' => 'hacker@example.com'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('user.name', 'Karim Uddin');
        $path = $this->affiliate->fresh()->avatar;
        Storage::disk('public')->assertExists($path);
        $this->assertSame('karim@example.com', $this->affiliate->fresh()->email, 'email is read-only');
        $this->as($token)->getJson('/api/v1/affiliate/me')->assertJsonPath('user.avatar', asset('storage/' . $path));

        $this->as($token)->postJson('/api/v1/affiliate/profile', ['name' => 'Karim Uddin', 'remove_avatar' => true])->assertOk()->assertJsonPath('user.avatar', null);
        Storage::disk('public')->assertMissing($path);

        $this->as($token)->postJson('/api/v1/affiliate/profile', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->as($token)->post('/api/v1/affiliate/profile', ['name' => 'K', 'avatar' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
    }

    public function test_password_change_signs_out_other_devices_only(): void
    {
        $here = $this->device('laptop');
        $phone = $this->device('phone');

        $this->as($here)->putJson('/api/v1/affiliate/password', ['current_password' => 'wrong', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->as($here)->putJson('/api/v1/affiliate/password', ['current_password' => 'secret123', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->as($here)->putJson('/api/v1/affiliate/password', ['current_password' => 'secret123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])->assertOk();
        $this->assertTrue(Hash::check('newpass123', $this->affiliate->fresh()->password));
        $this->as($here)->getJson('/api/v1/affiliate/me')->assertOk();
        $this->as($phone)->getJson('/api/v1/affiliate/me')->assertUnauthorized();
        $this->assertNotNull(UserDevice::where('device_id', 'phone')->value('revoked_at'));
        $this->assertNull(UserDevice::where('device_id', 'laptop')->value('revoked_at'));
    }

    public function test_devices_log_out_one(): void
    {
        Http::fake(['ipwho.is/*' => Http::response(['success' => true, 'ip' => '103.4.145.2', 'city' => 'Dhaka', 'country' => 'Bangladesh'])]);
        $here = $this->device('laptop');
        $phone = $this->device('phone', '103.4.145.2');
        $tablet = $this->device('tablet');

        $list = $this->as($here)->getJson('/api/v1/affiliate/devices')->assertOk()->json('data');
        $this->assertCount(3, $list);
        $byDevice = collect($list)->keyBy(fn ($d) => UserDevice::find($d['id'])->device_id);
        $this->assertSame('Dhaka, Bangladesh', $byDevice['phone']['location']);
        $this->assertNull($byDevice['laptop']['location'], 'localhost has no location');
        Http::assertSentCount(1);
        $this->assertSame(['laptop'], collect($list)->where('is_current', true)->map(fn ($d) => UserDevice::find($d['id'])->device_id)->values()->all());

        $this->as($here)->postJson('/api/v1/affiliate/logout', ['id' => UserDevice::where('device_id', 'phone')->value('id')])->assertOk();
        $this->as($phone)->getJson('/api/v1/affiliate/me')->assertUnauthorized();

        $this->as($tablet)->getJson('/api/v1/affiliate/me')->assertOk();
        $this->as($here)->getJson('/api/v1/affiliate/me')->assertOk();
        $this->assertSame(2, PersonalAccessToken::count());
        $this->as($here)->postJson('/api/v1/affiliate/logout', ['id' => 'others'])->assertUnprocessable();
    }
}
