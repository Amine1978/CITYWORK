<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Courrier numérisé et avis par SMS / WhatsApp : préférences de notification du client,
 * numérisation (d'office ou à la demande), fichiers scannés, journal des envois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('mobile', 20)->nullable()->after('telephone'); // E.164, ex. +21698123456
            $table->json('notif_canaux')->nullable(); // ["email", "sms", "whatsapp"]
            $table->dateTime('notif_consentement_le')->nullable();
            $table->boolean('numerisation_auto')->default(false);
        });

        Schema::table('formules', function (Blueprint $table) {
            $table->boolean('numerisation_incluse')->default(false);
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->string('scan_statut', 10)->nullable()->index(); // demande | fait
            $table->boolean('scan_contenu')->default(true); // contenu (pli ouvert) ou enveloppe seulement
            $table->dateTime('scan_demande_le')->nullable();
            $table->boolean('scan_par_client')->default(false);
            $table->dateTime('numerise_le')->nullable();
            $table->foreignId('consommation_id')->nullable()->constrained('consommations')->nullOnDelete();
        });

        Schema::create('courrier_fichiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courrier_id')->constrained()->cascadeOnDelete();
            $table->string('fichier', 255);
            $table->string('nom_original', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('taille');
            $table->unsignedSmallInteger('position')->default(1);
            $table->timestamps();
        });

        Schema::create('envois_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('courrier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('canal', 10); // email | sms | whatsapp
            $table->string('fournisseur', 20);
            $table->string('destinataire', 190);
            $table->text('message');
            $table->string('statut', 10)->index(); // envoye | simule | echec
            $table->string('reference', 120)->nullable();
            $table->string('erreur', 500)->nullable();
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });

        $now = now();
        if (! DB::table('services')->where('nom', 'Numérisation de courrier')->exists()) {
            DB::table('services')->insert(['nom' => 'Numérisation de courrier', 'unite' => 'pli', 'prix_unitaire' => 2000, 'actif' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        // Domiciliation Premium (démo) : scan du courrier inclus.
        DB::table('formules')->where('nom', 'Domiciliation Premium')->update(['numerisation_incluse' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('envois_notifications');
        Schema::dropIfExists('courrier_fichiers');
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consommation_id');
            $table->dropColumn(['scan_statut', 'scan_contenu', 'scan_demande_le', 'scan_par_client', 'numerise_le']);
        });
        Schema::table('formules', fn (Blueprint $table) => $table->dropColumn('numerisation_incluse'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['mobile', 'notif_canaux', 'notif_consentement_le', 'numerisation_auto']));
    }
};
