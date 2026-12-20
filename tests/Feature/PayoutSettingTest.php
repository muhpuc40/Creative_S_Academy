<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAdminIsActive;
use App\Models\Admin;
use App\Models\Instructor;
use App\Models\PayoutSetting;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Payout > Settings: two rows (affiliate, instructor); the admin keeps the rest of 100%. */
class PayoutSettingTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $affiliate = [], array $instructor = []): array
    {
        $row = ['is_active' => '1', 'auto_approve' => '0', 'hold_days' => 7, 'payout_day' => 10, 'min_payout_amount' => 500, 'payout_methods' => ['mfs', 'bank']];

        return [
            'affiliate' => $affiliate + ['commission_percent' => 10] + $row,
            'instructor' => $instructor + ['commission_percent' => 40] + $row,
        ];
    }

    private function actingAsAdmin(): Admin
    {
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);
        $this->actingAs($admin, 'web');

        return $admin;
    }

    public function test_the_migration_seeds_both_rows_and_the_admin_keeps_the_rest(): void
    {
        $this->assertSame(['affiliate', 'instructor'], PayoutSetting::orderBy('user_type')->pluck('user_type')->all());
        $this->assertSame('10.00', PayoutSetting::forAffiliates()->commission_percent);
        $this->assertSame('40.00', PayoutSetting::forInstructors()->commission_percent);
        $this->assertSame(50.0, PayoutSetting::adminPercent());
    }

    public function test_the_admin_page_shows_and_saves_both_rows(): void
    {
        $admin = $this->actingAsAdmin();
        $this->get(route('admin.payout-settings.edit'))->assertOk()
            ->assertSee('Commission split')->assertSee('Approve new instructors automatically')->assertSee('Bank transfer');

        $this->put(route('admin.payout-settings.update'), $this->form(
            ['commission_percent' => 15, 'payout_methods' => ['mfs']],
            ['commission_percent' => 35, 'auto_approve' => '1', 'payout_day' => 5, 'payout_methods' => ['bank', 'cash']],
        ))->assertRedirect()->assertSessionHasNoErrors();

        $affiliate = PayoutSetting::forAffiliates();
        $instructor = PayoutSetting::forInstructors();
        $this->assertSame(['15.00', ['mfs'], $admin->id], [$affiliate->commission_percent, $affiliate->payout_methods, $affiliate->updated_by]);
        $this->assertSame(['35.00', true, 5, ['bank', 'cash']], [$instructor->commission_percent, $instructor->auto_approve, $instructor->payout_day, $instructor->payout_methods]);
        $this->assertSame(50.0, PayoutSetting::adminPercent());
    }

    public function test_the_two_shares_cannot_pass_100_percent_and_a_payout_method_is_required(): void
    {
        $this->actingAsAdmin();

        $this->put(route('admin.payout-settings.update'), $this->form(['commission_percent' => 60], ['commission_percent' => 50]))
            ->assertSessionHasErrors('instructor.commission_percent');
        $this->put(route('admin.payout-settings.update'), $this->form([], ['payout_methods' => []]))
            ->assertSessionHasErrors('instructor.payout_methods');
        $this->put(route('admin.payout-settings.update'), $this->form(['payout_methods' => ['paypal']]))
            ->assertSessionHasErrors('affiliate.payout_methods.0');
        $this->put(route('admin.payout-settings.update'), $this->form(['payout_day' => 31]))
            ->assertSessionHasErrors('affiliate.payout_day');
        // payouts are round figures: the minimum is a multiple of 100
        foreach ([250, 50, 499.5] as $minimum) {
            $this->put(route('admin.payout-settings.update'), $this->form([], ['min_payout_amount' => $minimum]))
                ->assertSessionHasErrors('instructor.min_payout_amount');
        }

        $this->assertSame('10.00', PayoutSetting::forAffiliates()->commission_percent, 'nothing saved');
    }

    public function test_auto_approve_lets_a_new_instructor_in_at_once(): void
    {
        $this->seed(UserTypeDeviceLimitSeeder::class);
        config(['messaging.show_login_code' => true]);
        $this->app['env'] = 'local';
        PayoutSetting::forInstructors()->update(['auto_approve' => true]);

        $challenge = $this->postJson('/api/v1/instructor/register', [
            'name' => 'Nadia Rahman', 'email' => 'nadia@example.com', 'phone' => '01712345673', 'password' => 'secret123', 'device_id' => str_repeat('a', 64),
        ])->json('challenge_id');
        $code = $this->postJson('/api/v1/instructor/login/send-code', ['challenge_id' => $challenge, 'channel' => 'email'])->json('debug_code');
        $this->postJson('/api/v1/instructor/login/verify', ['challenge_id' => $challenge, 'code' => $code])->assertOk();

        $instructor = Instructor::firstOrFail();
        $this->assertTrue($instructor->isApproved());
        $this->assertSame(['approved'], $instructor->notifications()->pluck('type')->all());
    }
}
