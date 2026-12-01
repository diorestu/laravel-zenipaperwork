<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('mou_id')->nullable()->after('quotation_id')->constrained('mous')->nullOnDelete();
            $table->unsignedInteger('mou_period_number')->nullable()->after('mou_id');
            $table->date('mou_period_start')->nullable()->after('mou_period_number');
            $table->date('mou_period_end')->nullable()->after('mou_period_start');

            $table->index(['mou_id', 'mou_period_number']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['mou_id', 'mou_period_number']);
            $table->dropConstrainedForeignId('mou_id');
            $table->dropColumn(['mou_period_number', 'mou_period_start', 'mou_period_end']);
        });
    }
};
