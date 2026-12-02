<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mou_payment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mou_id')->constrained('mous')->cascadeOnDelete();
            $table->unsignedInteger('period_number');
            $table->string('label');
            $table->date('issue_date');
            $table->date('due_date');
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['mou_id', 'period_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mou_payment_schedules');
    }
};
