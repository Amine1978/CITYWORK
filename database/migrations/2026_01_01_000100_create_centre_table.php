<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paramètres uniques du centre (une seule ligne).
        Schema::create('centre', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120);
            $table->string('representant_legal', 120)->nullable();
            $table->string('matricule_fiscal', 40)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('horaires', 160)->nullable();
            $table->string('modele_facture', 20)->default('classique');
            $table->unsignedSmallInteger('cheque_retard_jours')->default(10);
            // Informations libres : [{"cle": "RIB", "valeur": "…"}, …]
            $table->json('infos')->nullable();
            $table->timestamps();
        });

        Schema::create('filiales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('centre_id')->constrained('centre')->cascadeOnDelete();
            $table->string('nom', 120);
            $table->string('adresse', 255)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filiales');
        Schema::dropIfExists('centre');
    }
};
