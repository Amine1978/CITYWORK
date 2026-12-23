<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avis d'échéance (AE-AAAA-NNNN) : appel du montant d'un mois d'abonnement, envoyé avant la
 * période. Document non comptable : il ne crée ni facture ni mémoire et ne reçoit pas de
 * règlement. Un seul avis en cours par client et par mois (cle_active, vidée à l'annulation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avis_echeance', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('contrat_id')->nullable()->constrained()->nullOnDelete();
            $table->char('mois', 7)->index();
            $table->string('cle_active', 40)->nullable()->unique();
            $table->date('date');
            $table->date('echeance');
            $table->date('periode_du');
            $table->date('periode_au');
            $table->string('designation', 500);
            $table->unsignedSmallInteger('taux_tva');
            $table->bigInteger('total_ht');
            $table->bigInteger('tva');
            $table->bigInteger('timbre');
            $table->bigInteger('net');
            $table->text('client_snapshot');
            $table->json('centre_snapshot');
            $table->string('statut', 12)->default('emis')->index();
            $table->string('motif_annulation')->nullable();
            $table->string('envoi', 12)->nullable()->index();
            $table->string('destinataire')->nullable();
            $table->timestamp('envoye_le')->nullable();
            $table->string('envoi_erreur')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('centre', function (Blueprint $table) {
            $table->boolean('avis_automatique')->nullable()->after('cheque_retard_jours');
            $table->unsignedTinyInteger('avis_jours_avant')->nullable()->after('avis_automatique');
        });
    }

    public function down(): void
    {
        Schema::table('centre', function (Blueprint $table) {
            $table->dropColumn(['avis_automatique', 'avis_jours_avant']);
        });
        Schema::dropIfExists('avis_echeance');
    }
};
