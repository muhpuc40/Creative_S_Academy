<?php

namespace Tests\Feature\Affiliate;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\AffiliateProfile;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\PaymentCombo;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    use RefreshDatabase;

    private function affiliate(string $email, string $phone): Affiliate
    {
        $affiliate = Affiliate::forceCreate(['name' => 'Aff', 'email' => $email, 'phone' => $phone, 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => strtoupper(substr($email, 0, 4)) . '1', 'status' => AffiliateStatus::Approved]);

        return $affiliate;
    }

    private function student(string $name, string $email, string $phone): Student
    {
        return Student::forceCreate(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => Hash::make('secret123'), 'verified_at' => now()]);
    }

    public function test_clicks_and_signups_of_the_affiliate_only(): void
    {
        $me = $this->affiliate('rahim@example.com', '01812345670');
        $other = $this->affiliate('karim@example.com', '01812345671');
        $category = CourseCategory::forceCreate(['name' => 'Web', 'slug' => 'web']);
        $course = Course::forceCreate(['course_categories_id' => $category->id, 'title' => 'Full Stack', 'slug' => 'full-stack']);

        $chrome = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';
        PaymentCombo::forceCreate(['title' => 'Web Pack', 'slug' => 'pack', 'price_type' => 'percent', 'price_value' => 10, 'ends_at' => now()->addMonth()]);
        $a = AffiliateClick::create(['affiliate_id' => $me->id, 'visitor_token' => 'v1', 'course_list_id' => $course->id, 'user_agent' => $chrome, 'referer' => 'https://m.facebook.com/post/1', 'landing_url' => 'http://x/courses/full-stack?ref=R', 'landing_path' => '/courses/full-stack']);
        $b = AffiliateClick::create(['affiliate_id' => $me->id, 'visitor_token' => 'v1', 'landing_url' => 'http://x/?ref=R', 'landing_path' => '/']);
        $c = AffiliateClick::create(['affiliate_id' => $me->id, 'visitor_token' => 'v2', 'landing_url' => 'http://x/combos/pack?ref=R', 'landing_path' => '/combos/pack']);
        AffiliateClick::create(['affiliate_id' => $me->id, 'visitor_token' => 'v4', 'landing_url' => 'http://x/courses?ref=R', 'landing_path' => '/courses']);
        AffiliateClick::create(['affiliate_id' => $other->id, 'visitor_token' => 'v9']);
        $old = AffiliateClick::create(['affiliate_id' => $me->id, 'visitor_token' => 'v3']);
        $old->forceFill(['created_at' => now()->subDays(40)])->save();

        AffiliateAttribution::create(['affiliate_id' => $me->id, 'student_id' => $this->student('Rahim Uddin Hossain', 's1@example.com', '01712345670')->id,
            'affiliate_click_id' => $a->id, 'visitor_token' => 'v1', 'status' => AttributionStatus::Converted, 'expires_at' => now()->addDays(20)]);
        AffiliateAttribution::create(['affiliate_id' => $me->id, 'student_id' => $this->student('Nusrat', 's2@example.com', '01712345671')->id,
            'affiliate_click_id' => $c->id, 'visitor_token' => 'v2', 'status' => AttributionStatus::Open, 'expires_at' => now()->addDays(5)->addHour()]);

        $token = $me->createToken('t')->plainTextToken;

        $res = $this->withToken($token)->getJson('/api/v1/affiliate/referrals')->assertOk()
            ->assertJsonPath('summary', ['clicks' => 4, 'visitors' => 3, 'signups' => 2, 'bought' => 1, 'conversion_rate' => 66.7])
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.page', '/courses')
            ->assertJsonPath('data.1.page', 'Web Pack')
            ->assertJsonPath('data.1.result', 'signed_up')
            ->assertJsonPath('data.2.page', 'Home')
            ->assertJsonPath('data.2.source', 'Direct')
            ->assertJsonPath('data.2.result', 'visited')
            ->assertJsonPath('data.3.page', 'Full Stack')
            ->assertJsonPath('data.3.source', 'facebook.com')
            ->assertJsonPath('data.3.device', 'Chrome · Android')
            ->assertJsonPath('data.3.result', 'bought')
            ->assertJsonPath('pages', [
                ['value' => 'home', 'title' => 'Home', 'group' => null],
                ['value' => 'course:full-stack', 'title' => 'Full Stack', 'group' => 'Courses'],
                ['value' => 'combo:pack', 'title' => 'Web Pack', 'group' => 'Combos'],
                ['value' => 'other', 'title' => 'Other pages', 'group' => null],
            ]);
        $this->assertStringNotContainsString('v1', $res->getContent());

        $this->getJson('/api/v1/affiliate/referrals?period=all')->assertJsonPath('summary.clicks', 5);
        $this->getJson('/api/v1/affiliate/referrals?landing=course:full-stack')->assertJsonPath('summary.clicks', 1)->assertJsonPath('summary.signups', 1);
        $this->getJson('/api/v1/affiliate/referrals?landing=home')->assertJsonPath('summary.clicks', 1)->assertJsonPath('summary.signups', 0);
        $this->getJson('/api/v1/affiliate/referrals?landing=combo:pack')->assertJsonPath('summary.clicks', 1)->assertJsonPath('summary.signups', 1);
        $this->getJson('/api/v1/affiliate/referrals?landing=other')->assertJsonPath('summary.clicks', 1)->assertJsonPath('data.0.page', '/courses');
        $this->getJson('/api/v1/affiliate/referrals?landing=nonsense')->assertJsonPath('summary.clicks', 0);

        $this->getJson('/api/v1/affiliate/referrals?tab=signups')->assertOk()
            ->assertJsonPath('data.0.student', 'Nusrat')
            ->assertJsonPath('data.0.status', 'waiting')
            ->assertJsonPath('data.0.days_left', 5)
            ->assertJsonPath('data.0.page', 'Web Pack')
            ->assertJsonPath('data.0.email', 's2@example.com')
            ->assertJsonPath('data.1.student', 'Rahim H.')
            ->assertJsonPath('data.1.status', 'bought')
            ->assertJsonMissingPath('data.0.phone');

        $this->getJson('/api/v1/affiliate/referrals?period=year')->assertUnprocessable();
    }
}
