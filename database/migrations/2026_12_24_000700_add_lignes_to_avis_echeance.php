<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avis d'échéance : détail des lignes (renouvellement en cours de mois : une ligne par
 * contrat, au prorata). Les avis existants gardent leur désignation unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('avis_echeance', function (Blueprint $table) {
            $table->json('lignes')->nullable()->after('designation');
        });
    }

    public function down(): void
    {
        Schema::table('avis_echeance', function (Blueprint $table) {
            $table->dropColumn('lignes');
        });
    }
};
