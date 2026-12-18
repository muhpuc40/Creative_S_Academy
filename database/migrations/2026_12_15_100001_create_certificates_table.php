<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificates of completion: one per student per course, issued on its own by
 * App\Services\Certificate\CertificateService once the course is completed (100% progress) and
 * every due of it is paid. `data` keeps a copy of what the certificate prints, so a later change
 * to the student's name or the course title doesn't change a certificate already issued.
 * An admin can reject one (with a reason): its public page and PDF stop working until restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->string('certificate_no', 30)->unique();           // CSA-2612-0001 (Certificate::NUMBER_PREFIX)
            $table->string('token', 40)->unique();                    // random, for the public link: certificate.<domain>/{token}
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('enrollment_id')->unique()->constrained('enrolled_user_list')->restrictOnDelete();
            $table->foreignId('course_list_id')->constrained('course_list')->restrictOnDelete();
            $table->foreignId('batch_list_id')->constrained('batch_list')->restrictOnDelete();
            $table->json('data');                                      // what the certificate prints (see CertificateService::snapshot())
            $table->timestamp('issued_at');
            $table->timestamp('emailed_at')->nullable();              // last time the email went out
            $table->timestamp('sms_sent_at')->nullable();             // last time the SMS (with the link) went out
            $table->text('reject_reason')->nullable();                // why an admin rejected it (admins only)
            $table->timestamp('rejected_at')->nullable();             // set = rejected: no public page, no PDF
            $table->foreignId('rejected_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'course_list_id']);         // one per student per course
            $table->index(['course_list_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
