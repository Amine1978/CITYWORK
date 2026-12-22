<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            // Comptes et journaux de l'export comptable ; null = plan tunisien standard (config).
            $table->json('comptabilite')->nullable()->after('charte');
        });
    }

    public function down(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            $table->dropColumn('comptabilite');
        });
    }
};
