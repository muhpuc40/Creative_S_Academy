<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Who gets what from a sale, and how they are paid. Exactly two rows: affiliate, instructor.
        // The admin keeps the rest (100 - affiliate % - instructor %); a sale with no affiliate gives that share to the admin too.
        // A commission copies the percent when the sale happens, so changing this never changes old commissions.
        Schema::create('payout_settings', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 20)->unique();                         // affiliate | instructor
            $table->boolean('is_active')->default(true);                       // affiliate: program on / off; instructor: commission on / off
            $table->boolean('auto_approve')->default(false);                   // approve new sign-ups without an admin
            $table->decimal('commission_percent', 5, 2)->default(0);           // share of every verified payment (instructor: into the batch's Instructor fund)
            $table->unsignedSmallInteger('hold_days')->default(0);             // wait after each verified payment (affiliate: before it is ready; instructor: before it can be settled)
            $table->decimal('min_payout_amount', 10, 2)->default(500);
            $table->unsignedTinyInteger('payout_day')->default(10);            // day of the month admin pays (1 to 28)
            $table->json('payout_methods');                                    // ["mfs", "bank", "cash"]: how they can be paid
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });

        $row = ['is_active' => true, 'auto_approve' => false, 'hold_days' => 0, 'min_payout_amount' => 500, 'payout_day' => 10,
            'payout_methods' => json_encode(['mfs', 'bank']), 'created_at' => now(), 'updated_at' => now()];

        DB::table('payout_settings')->insert([
            ['user_type' => 'affiliate', 'commission_percent' => 10] + $row,
            ['user_type' => 'instructor', 'commission_percent' => 40] + $row,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_settings');
    }
};
