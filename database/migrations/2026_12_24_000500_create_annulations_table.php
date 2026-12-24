<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Annulation des réservations (salles, bureaux) avec ou sans frais : historique des
 * annulations, frais facturés comme une consommation de service, réglages du centre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);                 // salle, bureau
            $table->string('libelle', 255);              // « Salle Carthage, 15/01/2027 (matin) »
            $table->date('debut');
            $table->date('fin');
            $table->unsignedBigInteger('reference');    // montant HT de référence, millimes
            $table->unsignedBigInteger('frais');        // frais HT retenus, millimes
            $table->string('regle', 12);                 // gratuit (préavis respecté), frais, offert (accueil)
            $table->boolean('par_le_client')->default(false);
            $table->foreignId('consommation_id')->nullable()->constrained('consommations')->nullOnDelete();
            $table->json('pieces_annulees')->nullable(); // numéros des pièces annulées
            $table->foreignId('contrat_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'created_at']);
        });

        Schema::table('centre', function (Blueprint $table) {
            $table->json('annulation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annulations');
        Schema::table('centre', function (Blueprint $table) {
            $table->dropColumn('annulation');
        });
    }
};
