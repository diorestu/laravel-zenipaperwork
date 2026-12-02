<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('quotation_number_prefix')->default('QUO')->after('invoice_next_number');
            $table->string('quotation_number_format')->default('{PREFIX}/{YYYY}/{MM}/{NUMBER}')->after('quotation_number_prefix');
            $table->unsignedInteger('quotation_number_padding')->default(4)->after('quotation_number_format');
            $table->unsignedInteger('quotation_next_number')->default(1)->after('quotation_number_padding');

            $table->string('mou_number_prefix')->default('MOU')->after('quotation_next_number');
            $table->string('mou_number_format')->default('{PREFIX}/{ROMAN}/{YYYY}/{NUMBER}')->after('mou_number_prefix');
            $table->unsignedInteger('mou_number_padding')->default(4)->after('mou_number_format');
            $table->unsignedInteger('mou_next_number')->default(1)->after('mou_number_padding');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'quotation_number_prefix',
                'quotation_number_format',
                'quotation_number_padding',
                'quotation_next_number',
                'mou_number_prefix',
                'mou_number_format',
                'mou_number_padding',
                'mou_next_number',
            ]);
        });
    }
};
