<?php

namespace Tests\Feature\Affiliate;

use App\Enums\AffiliateStatus;
use App\Models\Affiliate;
use App\Models\AffiliateClick;
use App\Models\AffiliateProfile;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AffiliateClickTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_click_on_a_course_page_remembers_the_course_by_slug(): void
    {
        $affiliate = Affiliate::forceCreate(['name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01812345670', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => 'RAHIM482', 'status' => AffiliateStatus::Approved]);
        $category = \App\Models\CourseCategory::forceCreate(['name' => 'Web', 'slug' => 'web']);
        $course = Course::forceCreate(['course_categories_id' => $category->id, 'title' => 'Full Stack', 'slug' => 'full-stack-web-development']);

        $this->postJson('/api/v1/ref/rahim482/click', ['course_slug' => 'full-stack-web-development'])->assertOk()->assertJsonPath('tracked', true);
        $this->postJson('/api/v1/ref/RAHIM482/click', ['course_slug' => 'no-such-course'])->assertOk()->assertJsonPath('tracked', true);
        $this->postJson('/api/v1/ref/RAHIM482/click')->assertOk();

        $this->postJson('/api/v1/ref/RAHIM482/click', ['landing_url' => 'https://site.com/combos/web-pack/?ref=RAHIM482'])->assertOk();

        $this->assertSame([$course->id, null, null, null], AffiliateClick::orderBy('id')->pluck('course_list_id')->all());
        $this->assertSame('/combos/web-pack', AffiliateClick::latest('id')->value('landing_path'));
    }
}
