<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // An instructor's Complete profile details (filled in from the instructor panel after sign-up; sign-up only asks
        // name, email, phone, password). One row per instructor, created the first time they save the form.
        // Login data, approval, designation and bio (shown to students) stay on instructors.
        Schema::create('instructor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_id')->unique()->constrained('instructors')->cascadeOnDelete();
            $table->text('address')->nullable();
            $table->string('district', 60)->nullable();
            $table->string('company')->nullable();
            $table->text('skills')->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->string('social_url')->nullable();                      // Facebook or LinkedIn profile
            $table->string('portfolio_url')->nullable();
            $table->text('teach_subjects')->nullable();                    // subjects or courses they can teach
            $table->string('demo_url')->nullable();                        // a class recording / teaching demo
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
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_profiles');
    }
};
