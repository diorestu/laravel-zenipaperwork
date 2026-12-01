<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mous', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();

            $table->string('number');
            $table->string('title');
            $table->string('attachment_ref')->nullable();
            $table->string('signing_location')->nullable();
            $table->date('signing_date');

            // Pihak Pertama (Company)
            $table->string('first_party_name');
            $table->string('first_party_position')->default('Direktur Utama');
            $table->string('first_party_company');
            $table->string('first_party_nib')->nullable();
            $table->text('first_party_address')->nullable();
            $table->string('first_party_business_field')->nullable();

            // Pihak Kedua (Client)
            $table->string('second_party_name');
            $table->string('second_party_position')->default('Direktur');
            $table->string('second_party_company');
            $table->string('second_party_nib')->nullable();
            $table->text('second_party_address')->nullable();
            $table->string('second_party_business_field')->nullable();

            // Contract Value, Period & Billing Schedule
            $table->decimal('contract_value', 15, 2)->default(0);
            $table->string('billing_cycle')->default('monthly'); // monthly, quarterly, yearly, one_time
            $table->decimal('billing_amount', 15, 2)->default(0);
            $table->unsignedSmallInteger('payment_due_days')->default(7);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('next_invoice_date')->nullable();
            $table->boolean('auto_generate_invoice')->default(true);

            // Scope of Work & Legal Clauses
            $table->json('scope_items')->nullable();
            $table->unsignedSmallInteger('work_days_per_month')->default(30);
            $table->unsignedSmallInteger('renewal_notice_days')->default(30);
            $table->unsignedSmallInteger('non_solicitation_years')->default(2);
            $table->decimal('non_solicitation_penalty', 15, 2)->default(100000000);

            $table->string('status')->default('draft'); // draft, sent, approved, completed, cancelled
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
            $table->index(['status', 'auto_generate_invoice', 'next_invoice_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mous');
    }
};
