<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices: one per verified payment, plus one BDT 0 invoice for whatever an order got for free
 * (a 100% voucher, a free course, a free renewal). Made once by App\Services\Invoice\InvoiceService
 * and never changed: `data` keeps a copy of everything the invoice prints, so later edits to a
 * course, a student or an account don't change an invoice that was already issued.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 30)->unique();               // INV-2612-0001
            $table->string('token', 40)->unique();                    // random, for the public link: invoice.<domain>/{token}
            $table->foreignId('order_list_id')->constrained('order_list')->restrictOnDelete();
            $table->foreignId('payment_list_id')->nullable()->unique()->constrained('payment_list')->restrictOnDelete();   // null = the BDT 0 invoice
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->decimal('amount', 12, 2);                          // money received with this invoice (0 for free)
            $table->json('data');                                      // what the invoice prints (see InvoiceService::snapshot())
            $table->timestamp('issued_at');
            $table->timestamp('emailed_at')->nullable();              // last time the email (with the PDF) went out
            $table->timestamp('sms_sent_at')->nullable();             // last time the SMS (with the link) went out
            $table->timestamps();

            $table->index(['student_id', 'issued_at']);
            $table->index('order_list_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
