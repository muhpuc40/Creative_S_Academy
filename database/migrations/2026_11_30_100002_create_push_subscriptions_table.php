<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Browser notifications (Web Push): one row per browser where a student turned them on.
     * Tied to the login that turned them on (token_id): logging out, "log out of all devices" or an
     * admin signing the student out deletes the token, and this row with it, so a shared computer
     * stops getting the previous student's notifications. The browser registers again after the
     * next login (the website does it on its own once permission was given).
     */
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 20);   // student (morph map)
            $table->unsignedBigInteger('user_id');
            $table->foreignId('token_id')->unique()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('endpoint', 500)->unique();   // the browser's push service address
            $table->string('public_key', 100);           // p256dh, base64url
            $table->string('auth_token', 50);            // auth secret, base64url
            $table->timestamps();

            $table->index(['user_type', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
