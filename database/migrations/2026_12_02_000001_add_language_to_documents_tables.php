<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('language', 5)->default('id')->after('status');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->string('language', 5)->default('id')->after('status');
        });

        Schema::table('mous', function (Blueprint $table) {
            $table->string('language', 5)->default('id')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('language');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('language');
        });

        Schema::table('mous', function (Blueprint $table) {
            $table->dropColumn('language');
        });
    }
};
