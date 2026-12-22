<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();
            $table->string('type', 12);
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('contrat_id')->nullable()->constrained()->nullOnDelete();
            // Un devis ne se convertit qu'une fois.
            $table->foreignId('devis_id')->nullable()->unique()->constrained('devis')->restrictOnDelete();
            $table->date('date');
            $table->date('echeance');
            $table->date('periode_du')->nullable();
            $table->date('periode_au')->nullable();
            // Mois facturé (AAAA-MM) des factures d'abonnement.
            $table->char('mois', 7)->nullable();
            // Copie de « mois » tant que la facture n'est pas annulée : l'index unique
            // garantit une seule facture d'abonnement active par client et par mois.
            $table->char('mois_actif', 7)->nullable();
            $table->unsignedSmallInteger('taux_tva');
            $table->unsignedBigInteger('total_ht');
            $table->unsignedBigInteger('tva');
            $table->unsignedBigInteger('timbre');
            $table->unsignedBigInteger('net');
            $table->unsignedBigInteger('montant_regle')->default(0);
            $table->string('statut', 12)->default('a_payer');
            $table->string('modele', 12);
            // Coordonnées figées à l'émission (le client est chiffré : il contient le MF/CIN).
            $table->text('client_snapshot');
            $table->json('centre_snapshot');
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['client_id', 'mois_actif']);
            $table->index(['statut', 'echeance']);
            $table->index('date');
        });

        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('designation', 255);
            $table->unsignedInteger('quantite');
            $table->string('unite', 12)->nullable();
            $table->unsignedBigInteger('prix_unitaire');
            $table->unsignedBigInteger('montant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facture_lignes');
        Schema::dropIfExists('factures');
    }
};
