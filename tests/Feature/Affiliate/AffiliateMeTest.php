<?php

namespace Tests\Feature\Affiliate;

use App\Enums\AffiliateStatus;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AffiliateMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_includes_program_status_and_ref_code(): void
    {
        $affiliate = Affiliate::forceCreate(['name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01812345670', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => 'RAHIM482', 'status' => AffiliateStatus::Pending]);
        $token = $affiliate->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/affiliate/me')->assertOk()
            ->assertJsonPath('user_type', 'affiliate')
            ->assertJsonPath('affiliate.status', 'pending')
            ->assertJsonPath('affiliate.ref_code', 'RAHIM482');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/student/me')->assertForbidden();
    }

    public function test_commission_rate_shows_the_program_rules_to_affiliates_only(): void
    {
        \App\Models\PayoutSetting::forAffiliates()->update(['commission_percent' => 12.5, 'min_payout_amount' => 800, 'payout_methods' => ['mfs']]);
        $affiliate = Affiliate::forceCreate(['name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01812345670', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        $token = $affiliate->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/affiliate/commission-rate')->assertOk()
            ->assertJsonPath('commission_percent', 12.5)
            ->assertJsonPath('payout_methods', ['mfs'])
            ->assertJsonPath('cookie_days', 30)
            ->assertJsonPath('min_payout_amount', 800)
            ->assertJsonMissingPath('auto_approve');

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/v1/affiliate/commission-rate')->assertUnauthorized();
        $this->getJson('/api/v1/student/commission-rate')->assertNotFound();
    }
}
