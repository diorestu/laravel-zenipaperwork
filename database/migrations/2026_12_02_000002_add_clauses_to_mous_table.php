<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mous', function (Blueprint $table) {
            $table->json('clauses')->nullable()->after('scope_items');
        });
    }

    public function down(): void
    {
        Schema::table('mous', function (Blueprint $table) {
            $table->dropColumn('clauses');
        });
    }
};
