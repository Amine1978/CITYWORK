<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventilation de la TVA d'une dépense par taux : une facture peut en porter plusieurs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depenses', function (Blueprint $table) {
            $table->json('lignes_tva')->nullable()->after('tva')->comment('[{taux, ht, tva}] en centièmes de % et millimes');
        });
    }

    public function down(): void
    {
        Schema::table('depenses', fn (Blueprint $table) => $table->dropColumn('lignes_tva'));
    }
};
