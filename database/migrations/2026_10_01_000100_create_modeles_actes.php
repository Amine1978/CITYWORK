<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versions des modèles de documents (contrats, attestation). La dernière version d'un type
 * est en vigueur ; sans version, le texte d'origine (code) s'applique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modeles_actes', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->unsignedInteger('version');
            $table->json('contenu');
            $table->string('note', 190)->nullable();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['type', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modeles_actes');
    }
};
