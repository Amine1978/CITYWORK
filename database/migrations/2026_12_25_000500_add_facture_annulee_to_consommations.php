<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trace de la pièce annulée d'une consommation redevenue « à facturer » : si l'avoir
 * d'annulation est supprimé (erreur de saisie), la consommation est rattachée de nouveau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consommations', function (Blueprint $table) {
            $table->foreignId('facture_annulee_id')->nullable()->after('facture_id')->constrained('factures')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('consommations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('facture_annulee_id');
        });
    }
};
