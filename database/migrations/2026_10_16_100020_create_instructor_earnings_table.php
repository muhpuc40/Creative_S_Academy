<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One instructor's share of one settlement: their money, available at once, then requested and paid
        // through instructor_payouts. The class counts are kept as a record of why.
        Schema::create('instructor_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_settlement_id')->constrained('instructor_settlements')->restrictOnDelete();
            $table->foreignId('instructor_id')->constrained('instructors')->restrictOnDelete();
            $table->foreignId('batch_list_id')->constrained('batch_list')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('recorded_count')->default(0);   // their recorded classes in the batch then
            $table->unsignedSmallInteger('live_count')->default(0);       // their held live classes in the batch then
            $table->string('status', 20)->default('available');            // available | requested | paid
            $table->foreignId('instructor_payout_id')->nullable()->constrained('instructor_payouts')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['instructor_id', 'status']);
            $table->index('batch_list_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_earnings');
    }
};
