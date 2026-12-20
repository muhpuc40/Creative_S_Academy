<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A batch's Instructor fund: the instructors' share of ONE verified payment for one course (a full
        // payment, one installment, or a renewal fee). The admin later settles the fund among the batch's
        // instructors. The rate is COPIED from payout_settings (instructor row) when the payment is verified.
        Schema::create('instructor_fund_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_list_id')->constrained('batch_list')->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->foreignId('order_item_installment_id')->unique()->constrained('order_item_installments')->restrictOnDelete();   // the due it came from (once)
            $table->foreignId('payment_id')->nullable()->constrained('payment_list')->nullOnDelete();
            $table->decimal('rate_percent', 5, 2);
            $table->decimal('base_amount', 12, 2);                         // what the student paid for this course in that payment
            $table->decimal('amount', 12, 2);                              // what went into the fund
            $table->timestamp('available_at');                             // payment verified + hold_days: can be settled from then
            $table->timestamps();

            $table->index(['batch_list_id', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_fund_entries');
    }
};
