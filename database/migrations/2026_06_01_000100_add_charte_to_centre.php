<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            // Fichiers sur le disque privé « local », servis par la route marque.logo.
            $table->string('logo', 190)->nullable()->after('infos');
            $table->string('logo_sombre', 190)->nullable()->after('logo');
            // Charte : {"primaire": "#…", "secondaire": "#…", "accent": "#…"} ; null = charte d'origine.
            $table->json('charte')->nullable()->after('logo_sombre');
        });
    }

    public function down(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            $table->dropColumn(['logo', 'logo_sombre', 'charte']);
        });
    }
};
