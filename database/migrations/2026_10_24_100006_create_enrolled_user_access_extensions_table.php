<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * History of an admin extending a student's access period by hand (the enrollment page's
 * "Extend access"). Paid renewals are recorded on their order item instead (order_items.renewed_until).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrolled_user_access_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrolled_user_list')->cascadeOnDelete();
            $table->foreignId('extended_by')->nullable()->constrained('admins')->nullOnDelete();
            // dateTime, not timestamp: on MySQL / MariaDB with explicit_defaults_for_timestamp=OFF (XAMPP)
            // a NOT NULL timestamp after the first one gets an invalid zero default (see payment_vouchers)
            $table->dateTime('previous_expires_at')->nullable();            // the end before (it may already have passed)
            $table->dateTime('new_expires_at');
            $table->unsignedSmallInteger('days_added');                     // days from the old end (or the moment of extending, if it was over)
            $table->string('reason');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrolled_user_access_extensions');
    }
};
