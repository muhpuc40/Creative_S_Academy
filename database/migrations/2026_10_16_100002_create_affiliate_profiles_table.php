<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The affiliate program data of one affiliate account.
        Schema::create('affiliate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->unique()->constrained('affiliates')->cascadeOnDelete();
            $table->string('ref_code', 30)->unique();                      // link = /ref/{ref_code}. The affiliate can change it.
            $table->timestamp('ref_code_changed_at')->nullable();
            $table->string('status', 20)->default('pending')->index();     // pending | approved | rejected | suspended
            // Complete profile (filled in from the affiliate panel after sign-up; sign-up only asks name, email, phone, password)
            $table->text('address')->nullable();
            $table->string('district', 60)->nullable();
            $table->text('work_plan')->nullable();                         // how they plan to promote the academy
            $table->json('promo_links')->nullable();                       // list of URLs (1-5)
            $table->string('id_type', 20)->nullable();                     // nid | passport
            $table->string('id_number', 30)->nullable();
            $table->string('id_documents')->nullable();                    // the ID scan (private disk path)
            // Payment receiving. mfs: provider = bKash / Nagad / Rocket, account = the number.
            // bank: provider = the bank name, account = the account number, branch = the branch name.
            $table->string('payout_method', 20)->nullable();               // mfs | bank
            $table->string('payout_provider', 60)->nullable();
            $table->string('payout_account', 60)->nullable();
            $table->string('payout_account_name')->nullable();
            $table->string('payout_branch', 100)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_profiles');
    }
};
