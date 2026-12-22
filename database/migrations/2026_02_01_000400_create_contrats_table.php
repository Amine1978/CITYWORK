<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contrats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formule_id')->constrained()->restrictOnDelete();
            $table->foreignId('bureau_id')->nullable()->constrained('bureaux')->nullOnDelete();
            $table->date('date_debut');
            $table->date('date_fin');
            // Prix mensuel HT négocié en millimes ; vide = équivalent mensuel de la formule.
            $table->unsignedBigInteger('prix_mensuel')->nullable();
            $table->string('statut', 12)->default('actif');
            $table->foreignId('precedent_id')->nullable()->constrained('contrats')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'date_debut']);
            $table->index(['statut', 'date_fin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contrats');
    }
};
