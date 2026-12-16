<?php

namespace Database\Seeders;

use App\Enums\AmountType;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\CourseContent;
use App\Models\CourseCurriculum;
use App\Models\CourseResource;
use App\Models\CourseReview;
use App\Models\Student;
use Illuminate\Database\Seeder;

/**
 * Two sample courses (php artisan db:seed --class=CourseDemoSeeder).
 * Each course: 1 stage with 1 module (2 videos, live class, notes, assignment, exam).
 *
 *  graphic-design              Graphic Design, no discount, full payment only
 *  full-stack-web-development  Web Development, 20% discount, price history, 2 installments
 *                              (neither installment locks the module)
 */
class CourseDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Course::withTrashed()->exists()) {
            return;
        }

        //  category slug => name, title, course slug, level, price, discount type, discount, old price, installments, module
        $courses = [
            ['graphic-design', 'Graphic Design', 'Graphic Design', 'graphic-design', 'Online', 6000, null, 0, null, false, 'Design Basics with Photoshop & Illustrator'],
            ['web-development', 'Web Development', 'Full Stack Web Development', 'full-stack-web-development', 'Offline', 12000, 'percent', 20, 15000, true, 'Build a Website with Laravel & React'],
        ];

        foreach ($courses as [$catSlug, $catName, $title, $slug, $level, $price, $dType, $dValue, $oldPrice, $installments, $moduleTitle]) {
            $category = CourseCategory::create(['slug' => $catSlug, 'name' => $catName, 'description' => "{$catName} courses"]);

            $course = Course::create([
                'course_categories_id' => $category->id,
                'title' => $title,
                'slug' => $slug,
                'description' => "{$title}: learn step by step with live classes, recorded lessons, exams and assignments. Perfect for beginners.",
                'thumbnail' => "https://picsum.photos/seed/{$slug}/640/360",
                'preview_video' => "https://example.com/preview/{$slug}.mp4",
                'level' => $level,
                'status' => 'published',
                'is_active' => true,
            ]);

            $this->curriculum($course, $moduleTitle);

            if ($oldPrice) {
                $course->changePrice($oldPrice, null, 0, false);   // price history: old price stays in the table
            }
            $course->changePrice($price, $dType ? AmountType::from($dType) : null, $dValue, false, ['access_days' => 180, 'renewal_fee' => 2000, 'renewal_days' => 180]);

            if ($installments) {
                $rules = $course->prices()->where('is_active', true)->first()->paymentRules();
                foreach ([['Admission', 50], ['Second installment', 50]] as $i => [$name, $percent]) {
                    $rules->create([
                        'course_list_id' => $course->id, 'course_modules_id' => null,   // no module lock
                        'rule_name' => $name, 'amount_type' => 'percent', 'amount' => $percent, 'sort_order' => $i + 1,
                    ]);
                }
            }

            foreach (['Build real projects', 'Understand the core concepts', 'Work with real tools', 'Be ready for a job or freelancing'] as $i => $t) {
                $course->learningOutcomes()->create(['title' => $t, 'sort_order' => $i + 1, 'is_active' => true]);
            }

            $course->faqs()->create(['question' => 'Do I need any experience?', 'answer' => 'No, we start from zero.', 'sort_order' => 1]);
            $course->faqs()->create(['question' => 'Will I get a certificate?', 'answer' => 'Yes, after you finish the course.', 'sort_order' => 2]);
        }

        $this->reviews();
    }

    /** One stage with one module holding every item type. */
    private function curriculum(Course $course, string $title): void
    {
        $stage = CourseCurriculum::create([
            'course_list_id' => $course->id, 'title' => 'Beginning', 'description' => "Beginning stage of {$course->title}",
            'duration' => 30, 'milestone_value' => 100, 'sort_order' => 1,
        ]);

        $module = $stage->modules()->create(['title' => $title, 'week' => 1, 'objective' => "Learn {$title}", 'sort_order' => 1]);

        foreach ([1, 2] as $part) {
            $video = CourseContent::create([
                'name' => "{$title} - Part {$part}",
                'thumbnail' => 'https://picsum.photos/seed/'.$course->slug.$part.'/320/180',
                'url' => 'https://example.com/videos/'.$course->slug.'-'.$part.'.mp4',
            ]);
            $module->items()->create([
                'item_type' => 'recorded', 'course_content_id' => $video->id, 'sort_order' => $part,
                'is_preview' => $part === 1,   // first lesson is a free preview
            ]);
        }
        $module->items()->create(['item_type' => 'live', 'objective' => "Live class: {$title}", 'sort_order' => 3]);
        $notes = CourseResource::create(['name' => "{$title} notes", 'url' => 'https://example.com/notes/'.$course->slug.'.pdf']);
        $module->items()->create(['item_type' => 'resources', 'course_resource_id' => $notes->id, 'sort_order' => 4]);
        $module->items()->create(['item_type' => 'assignment', 'objective' => "Assignment: {$title}", 'sort_order' => 5]);
        $module->items()->create(['item_type' => 'exam', 'objective' => "Exam: {$title}", 'sort_order' => 6]);
    }

    /** Two approved reviews per course. */
    private function reviews(): void
    {
        $students = Student::orderBy('id')->pluck('id')->all();
        if (count($students) < 2) {
            return;
        }

        $plan = [
            'graphic-design' => [[5, 'Very clear teaching.'], [4, 'Good, but I wanted more projects.']],
            'full-stack-web-development' => [[5, 'Great course, worth the money.'], [4, 'The live classes helped a lot.']],
        ];

        foreach ($plan as $slug => $reviews) {
            $course = Course::where('slug', $slug)->first();
            foreach ($reviews as $i => [$rating, $comment]) {
                CourseReview::create(['course_list_id' => $course->id, 'student_id' => $students[$i], 'rating' => $rating, 'comment' => $comment, 'status' => 'approved']);
            }
        }
    }
}
