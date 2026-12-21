<?php

namespace Tests\Feature\Affiliate;

use App\Enums\AffiliateStatus;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Course;
use App\Models\PaymentCombo;
use App\Models\PayoutSetting;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** GET /api/v1/affiliate/share : the combos and courses an affiliate can share, with "You earn". */
class ShareTest extends TestCase
{
    use RefreshDatabase;

    private Affiliate $affiliate;

    protected function setUp(): void
    {
        parent::setUp();
        // Graphic Design ৳6,000; Full Stack Web Development ৳15,000 -> 12,000 - 20% = ৳9,600
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class]);
        PayoutSetting::forAffiliates()->update(['is_active' => true, 'commission_percent' => 7.33]);

        $this->affiliate = Affiliate::forceCreate(['name' => 'Aff', 'email' => 'dash.aff@example.com', 'phone' => '01812340009', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->affiliate->id, 'ref_code' => 'DASH1', 'status' => AffiliateStatus::Approved]);
    }

    private function share()
    {
        return $this->withToken($this->affiliate->createToken('t')->plainTextToken)->getJson('/api/v1/affiliate/share')->assertOk();
    }

    public function test_courses_newest_first_with_what_one_sale_earns(): void
    {
        $res = $this->share()
            ->assertJsonPath('approved', true)
            ->assertJsonPath('ref_code', 'DASH1')
            ->assertJsonPath('program_active', true)
            ->assertJsonCount(2, 'items');

        $web = $res->json('items.0');
        $this->assertSame(['course', 'Full Stack Web Development', '/courses/full-stack-web-development'], [$web['type'], $web['title'], $web['path']]);
        $this->assertEquals(9600, $web['price']);
        $this->assertEquals(12000, $web['old_price']);    // the course's own discount: struck-through price
        $this->assertEquals(703.68, $web['earn']);        // 9,600 x 7.33% = 703.68

        $design = $res->json('items.1');
        $this->assertEquals(6000, $design['price']);
        $this->assertNull($design['old_price']);
        $this->assertEquals(439.80, $design['earn']);     // 6,000 x 7.33% = 439.80
    }

    public function test_live_combos_come_first_and_hidden_ones_never_show(): void
    {
        $ids = Course::pluck('id')->all();
        $later = PaymentCombo::forceCreate(['title' => 'Later pack', 'slug' => 'later', 'price_type' => 'percent', 'price_value' => 10, 'ends_at' => now()->addMonth(), 'is_active' => true]);
        $soon = PaymentCombo::forceCreate(['title' => 'Soon pack', 'slug' => 'soon', 'price_type' => 'flat', 'price_value' => 13999.99, 'ends_at' => now()->addDays(3), 'is_active' => true]);
        $expired = PaymentCombo::forceCreate(['title' => 'Old pack', 'slug' => 'old', 'price_type' => 'percent', 'price_value' => 10, 'ends_at' => now()->subDay(), 'is_active' => true]);
        $off = PaymentCombo::forceCreate(['title' => 'Off pack', 'slug' => 'off', 'price_type' => 'percent', 'price_value' => 10, 'ends_at' => now()->addMonth(), 'is_active' => false]);
        foreach ([$later, $soon, $expired, $off] as $combo) {
            $combo->courses()->sync($ids);
        }

        $items = $this->share()->assertJsonCount(4, 'items')->json('items');

        $this->assertSame(['Soon pack', 'Later pack'], [$items[0]['title'], $items[1]['title']]);
        $this->assertSame(['combo', '/combos/soon', 2], [$items[0]['type'], $items[0]['path'], $items[0]['course_count']]);
        $this->assertEquals(13999.99, $items[0]['price']);
        $this->assertEquals(15600, $items[0]['old_price']);  // 6,000 + 9,600
        $this->assertEquals(1026.20, $items[0]['earn']);      // 13,999.99 x 7.33% = 1,026.199... -> 1,026.20
        $this->assertEquals(14040, $items[1]['price']);       // 15,600 - 10%
        $this->assertNotNull($items[0]['ends_at']);

        // a course inside stops being published: the combo goes, like on the website
        Course::where('slug', 'graphic-design')->update(['is_active' => false]);
        $items = $this->share()->assertJsonCount(1, 'items')->json('items');
        $this->assertSame('course', $items[0]['type']);
    }

    public function test_a_paused_program_shows_the_items_without_earnings(): void
    {
        PayoutSetting::forAffiliates()->update(['is_active' => false]);

        $this->share()->assertJsonPath('program_active', false)->assertJsonCount(2, 'items')->assertJsonPath('items.0.earn', null);
    }

    public function test_an_affiliate_not_approved_gets_nothing_to_share(): void
    {
        foreach ([AffiliateStatus::Pending, AffiliateStatus::Rejected, AffiliateStatus::Suspended] as $status) {
            $this->affiliate->profile->update(['status' => $status]);
            $this->share()->assertJsonPath('approved', false)->assertJsonPath('ref_code', null)->assertJsonPath('items', []);
        }
    }

    public function test_only_affiliates_can_open_it(): void
    {
        $this->getJson('/api/v1/affiliate/share')->assertUnauthorized();
        $this->getJson('/api/v1/instructor/share')->assertNotFound();
    }
}
