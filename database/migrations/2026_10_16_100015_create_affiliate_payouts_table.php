<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Money sent to an affiliate: they request all their ready commissions at once (at least the minimum
        // payout), the admin pays it (with the reference of the transfer) or rejects it (the money is ready again).
        Schema::create('affiliate_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained('affiliates')->restrictOnDelete();
            $table->decimal('amount', 12, 2);                              // all their ready money when they asked
            $table->string('status', 20)->default('requested');            // requested | paid | rejected
            $table->timestamp('requested_at')->useCurrent();
            $table->foreignId('paid_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('trx_id', 60)->nullable();                      // reference of the money sent
            $table->foreignId('rejected_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('reject_reason')->nullable();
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
