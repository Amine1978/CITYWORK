<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Facturation d'abonnement à l'avance : une pièce peut couvrir plusieurs mois.
 * Chaque mois couvert a sa ligne ; l'index unique (client, mois_actif) garantit
 * une seule pièce d'abonnement par client et par mois (mois_actif vidé à l'annulation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->char('mois_fin', 7)->nullable()->after('mois');
        });

        Schema::create('facture_mois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->char('mois', 7);
            $table->char('mois_actif', 7)->nullable();
            $table->unique(['client_id', 'mois_actif']);
            $table->index('mois');
        });

        DB::statement('INSERT INTO facture_mois (facture_id, client_id, mois, mois_actif)
            SELECT id, client_id, mois, mois_actif FROM factures WHERE mois IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('facture_mois');
        Schema::table('factures', function (Blueprint $table) {
            $table->dropColumn('mois_fin');
        });
    }
};
