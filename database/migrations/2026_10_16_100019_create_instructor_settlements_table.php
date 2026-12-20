<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The admin shares part (or all) of a batch's Instructor fund among its instructors, any time, any
        // number of times. What is shared never exceeds the fund's ready money not shared yet.
        Schema::create('instructor_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_list_id')->constrained('batch_list')->restrictOnDelete();
            $table->decimal('total_amount', 12, 2);
            $table->string('note')->nullable();                            // e.g. "December"
            $table->foreignId('settled_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('batch_list_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_settlements');
    }
};
