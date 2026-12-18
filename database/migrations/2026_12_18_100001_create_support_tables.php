<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support tickets for students, affiliates and instructors; admins answer them in the admin panel.
 * A ticket is a thread of messages; any message can carry files. Nothing is ever deleted.
 * See App\Services\Support\SupportService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_no', 30)->unique();                     // TKT-2612-0001
            $table->string('user_type', 20);                               // student | affiliate | instructor
            $table->unsignedBigInteger('user_id');                         // who opened it
            $table->string('subject', 150);
            $table->string('status', 20)->default('open');                 // open | answered | closed (App\Enums\TicketStatus)
            $table->timestamp('last_reply_at');                            // newest message, for sorting
            $table->string('last_reply_by', 10);                           // user | admin: whose turn it is
            $table->timestamp('user_read_at')->nullable();                 // the user last opened it
            $table->timestamp('admin_read_at')->nullable();                // an admin last opened it
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('admins')->nullOnDelete();   // empty + closed_at: the user closed it
            $table->timestamps();

            $table->index(['user_type', 'user_id', 'status']);
            $table->index(['status', 'last_reply_at']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();   // empty: written by the ticket's owner
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('support_ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_message_id')->constrained('support_ticket_messages')->cascadeOnDelete();
            $table->string('path');                                        // on the private disk: support/{ticket id}/...
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');                               // bytes
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_attachments');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
    }
};
