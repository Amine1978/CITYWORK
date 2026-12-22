<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devis', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('formule_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->date('valable_jusqu_au');
            $table->date('periode_du');
            $table->date('periode_au');
            // Montants en millimes, taux en centièmes de pour cent.
            $table->unsignedSmallInteger('taux_tva');
            $table->unsignedBigInteger('total_ht');
            $table->unsignedBigInteger('tva');
            $table->unsignedBigInteger('timbre');
            $table->unsignedBigInteger('net');
            $table->string('statut', 12)->default('en_attente');
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['statut', 'date']);
        });

        Schema::create('devis_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devis_id')->constrained('devis')->cascadeOnDelete();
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
        Schema::dropIfExists('devis_lignes');
        Schema::dropIfExists('devis');
    }
};
