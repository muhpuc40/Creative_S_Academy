<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One course a student has access to: one row per order_item, not per order - a 3-course
        // order can enroll course A while B and C are still unpaid. Created the moment that
        // course's first installment is verified paid (PaymentService), which is also when the
        // matching affiliate_conversions row (if any) is made - see that table's own comment.
        Schema::create('enrolled_user_list', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained('order_items')->restrictOnDelete();
            $table->foreignId('course_list_id')->constrained('course_list')->restrictOnDelete();   // denormalized for fast "my courses" lookups
            $table->foreignId('batch_list_id')->constrained('batch_list')->restrictOnDelete();
            $table->timestamp('enrolled_at')->useCurrent();
            // Videos, recordings and resources open until this moment. Set at enrollment from the
            // price's access_days (counted from the batch start or the enrollment, whichever is later);
            // a paid renewal or the admin pushes it forward. null = no time limit.
            $table->timestamp('access_expires_at')->nullable();
            // The access_expires_at the "access ends soon" notification was sent for: one reminder per
            // end date, and a new one when a renewal or an admin moves the end (notifications:access-ending).
            $table->timestamp('access_reminded_for')->nullable();
            // Saved copy of ProgressService's result, so lists never recalculate. The true record is
            // enrolled_user_course_progress. completed_at is set once, when progress first reaches 100%.
            $table->decimal('progress_percent', 5, 2)->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'course_list_id']);              // "this student's enrollment in this course"
            $table->index(['course_list_id', 'batch_list_id']);
            $table->index('access_expires_at');
        });

        // order_items.renews_enrollment_id (a renewal) points here; added now that this table exists.
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreign('renews_enrollment_id')->references('id')->on('enrolled_user_list')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['renews_enrollment_id']);
        });
        Schema::dropIfExists('enrolled_user_list');
    }
};
