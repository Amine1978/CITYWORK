<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement en ligne : une tentative par clic « Payer », avec le prestataire, sa référence,
 * le montant, les frais (à la charge du centre) et le règlement créé une fois le paiement
 * confirmé auprès du prestataire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paiements_en_ligne', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('facture_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('avis_echeance_id')->nullable()->constrained('avis_echeance')->restrictOnDelete();
            $table->string('prestataire', 20);
            $table->string('reference_prestataire', 120)->nullable()->index();
            $table->unsignedBigInteger('montant'); // millimes
            $table->unsignedBigInteger('frais')->default(0); // millimes, charge du centre
            $table->string('statut', 12)->index(); // en_attente | paye | echoue | a_verifier
            $table->string('moyen', 30)->nullable(); // carte, wallet, e-DINAR… si le prestataire le donne
            $table->string('message', 500)->nullable();
            $table->foreignId('reglement_id')->nullable()->constrained('reglements')->nullOnDelete();
            $table->dateTime('paye_le')->nullable();
            $table->foreignId('initie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['facture_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements_en_ligne');
    }
};
