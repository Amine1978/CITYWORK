<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signatures_contrats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrat_id')->constrained('contrats')->cascadeOnDelete();
            $table->string('statut', 12)->default('envoyee'); // envoyee, signee, annulee
            $table->char('token_hash', 64)->unique();          // SHA-256 du jeton du lien
            $table->timestamp('expire_le');
            $table->string('email', 190);
            $table->timestamp('envoyee_le')->nullable();
            $table->unsignedSmallInteger('relances')->default(0);
            $table->json('acte');                               // données du contrat figées à l'envoi
            $table->longText('document_html');                  // texte présenté au signataire
            $table->char('document_hash', 64);                  // SHA-256 de ce texte
            $table->string('code_hash', 255)->nullable();       // code de confirmation (haché)
            $table->timestamp('code_expire_le')->nullable();
            $table->timestamp('code_envoye_le')->nullable();
            $table->unsignedTinyInteger('code_tentatives')->default(0);
            $table->timestamp('signee_le')->nullable();
            $table->string('signataire_nom', 120)->nullable();
            $table->string('signataire_qualite', 120)->nullable();
            $table->string('signature_mode', 10)->nullable();   // trace, saisie
            $table->string('signature_chemin', 190)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('pdf_chemin', 190)->nullable();
            $table->char('pdf_hash', 64)->nullable();
            $table->json('journal')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['contrat_id', 'statut']);
        });

        Schema::table('centre', function (Blueprint $table) {
            // Image de la signature du représentant légal (disque privé), apposée sur les contrats signés.
            $table->string('signature_representant', 190)->nullable()->after('comptabilite');
        });
    }

    public function down(): void
    {
        Schema::table('centre', fn (Blueprint $table) => $table->dropColumn('signature_representant'));
        Schema::dropIfExists('signatures_contrats');
    }
};
