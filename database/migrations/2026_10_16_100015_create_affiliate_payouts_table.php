<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Money sent to an affiliate: they ask for an amount of their available balance (a multiple of 100, at
        // least the minimum payout); the admin pays it (with the reference of the transfer) or rejects it, or they
        // cancel it while it waits. Rejected/cancelled money is back in their balance.
        Schema::create('affiliate_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained('affiliates')->restrictOnDelete();
            $table->decimal('amount', 12, 2);                              // what they asked for (a multiple of 100)
            $table->string('status', 20)->default('requested');            // requested | paid | rejected | cancelled
            $table->timestamp('requested_at')->useCurrent();
            $table->foreignId('paid_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('trx_id', 60)->nullable();                      // reference of the money sent
            // where the money was sent: copied from their profile when the admin marks it paid, so a later change
            // of their account doesn't rewrite old payouts
            $table->string('payout_method', 20)->nullable();               // mfs | bank
            $table->string('payout_provider', 60)->nullable();
            $table->string('payout_account', 60)->nullable();
            $table->string('payout_account_name')->nullable();
            $table->string('payout_branch', 100)->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();                 // they took it back before it was paid
            $table->text('note')->nullable();                              // admin's note to them (optional)
            $table->timestamps();

            $table->index(['affiliate_id', 'status']);
            $table->index(['status', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_payouts');
    }
};
