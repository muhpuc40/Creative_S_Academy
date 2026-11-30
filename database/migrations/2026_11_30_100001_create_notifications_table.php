<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laravel's database notifications (the bell on the student dashboard). One row per student per
     * message: type = the kind (payment_verified, class_added, ...), data = {title, body, url} as
     * shown. Read ones are deleted after 90 days and the rest after 180 (notifications:prune).
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 50);
            $table->morphs('notifiable');   // student + id
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);   // the unread count
            $table->index('created_at');                                      // pruning
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
