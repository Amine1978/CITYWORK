<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paramètres réglables depuis l'interface (TVA, timbre, délais, horaires des salles,
 * relances…) : valeurs qui remplacent celles de config/citywork.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            $table->json('parametres')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            $table->dropColumn('parametres');
        });
    }
};
