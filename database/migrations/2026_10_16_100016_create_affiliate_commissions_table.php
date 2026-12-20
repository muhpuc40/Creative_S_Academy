<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The affiliate's share of ONE verified payment for one course (a full payment, or one installment).
        // One sale (affiliate_conversions) earns once per payment. The rate is COPIED from payout_settings
        // (affiliate row) at the moment the payment is verified, so a later change never touches earned rows.
        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained('affiliates')->restrictOnDelete();
            $table->foreignId('affiliate_conversion_id')->constrained('affiliate_conversions')->restrictOnDelete();
            $table->foreignId('order_item_installment_id')->unique()->constrained('order_item_installments')->restrictOnDelete();   // the due it was earned from (once)
            $table->foreignId('payment_id')->nullable()->constrained('payment_list')->nullOnDelete();
            $table->foreignId('affiliate_payout_id')->nullable()->constrained('affiliate_payouts')->nullOnDelete();
            $table->string('rate_type', 10);                               // percent | flat
            $table->decimal('rate_value', 10, 2);
            $table->decimal('base_amount', 12, 2);                         // what the student paid for this course in that payment
            $table->decimal('amount', 12, 2);                              // commission in taka
            $table->string('status', 20)->default('available');            // available | requested | paid
            $table->timestamp('available_at')->nullable();                 // payment verified + hold_days (until then: on hold)
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['affiliate_id', 'status']);
            $table->index('affiliate_conversion_id');
            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_commissions');
    }
};
