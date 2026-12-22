<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relevés bancaires importés pour le rapprochement, et leurs lignes retenues (crédits des
 * comptes clients 411). Les lignes écartées (débits, autres comptes) ne sont que comptées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('releves_importes', function (Blueprint $table) {
            $table->id();
            $table->string('fichier', 190);
            $table->string('format', 10);
            $table->unsignedInteger('lignes_lues')->default(0);
            $table->unsignedInteger('ignorees_debit')->default(0);
            $table->unsignedInteger('ignorees_compte')->default(0);
            $table->date('du')->nullable();
            $table->date('au')->nullable();
            $table->foreignId('importe_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('releve_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('releve_id')->constrained('releves_importes')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->date('date_operation');
            $table->string('libelle', 255);
            $table->string('reference', 60)->nullable();
            $table->string('compte', 30)->nullable();
            $table->unsignedBigInteger('montant');
            $table->string('mode', 12);
            $table->string('statut', 12);
            // Empreinte date + montant + référence, pour repérer les doublons entre relevés.
            $table->char('empreinte', 40);
            $table->foreignId('facture_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('score')->nullable();
            $table->json('raisons')->nullable();
            $table->foreignId('reglement_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('traite_le')->nullable();
            $table->foreignId('traite_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('empreinte');
            $table->index(['releve_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('releve_lignes');
        Schema::dropIfExists('releves_importes');
    }
};
