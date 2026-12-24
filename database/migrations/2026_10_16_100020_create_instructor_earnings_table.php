<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One instructor's share of one settlement: their money at once. Payouts don't touch these rows: what
        // they can ask for = their earnings - payouts asked/paid. The class counts are kept as a record of why.
        Schema::create('instructor_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_settlement_id')->constrained('instructor_settlements')->restrictOnDelete();
            $table->foreignId('instructor_id')->constrained('instructors')->restrictOnDelete();
            $table->foreignId('batch_list_id')->constrained('batch_list')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('recorded_count')->default(0);   // their recorded classes in the batch then
            $table->unsignedSmallInteger('live_count')->default(0);       // their held live classes in the batch then
            $table->timestamp('available_at')->nullable();                // settled + hold_days: in their balance from then (null = at once)
            $table->timestamps();

            $table->index(['instructor_id', 'available_at']);
            $table->index('batch_list_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_earnings');
    }
};
