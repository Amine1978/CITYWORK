<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Avoir d'annulation totale d'une facture émise (une facture n'est jamais modifiée).
        Schema::create('avoirs', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();
            $table->foreignId('facture_id')->unique()->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('motif', 255);
            $table->unsignedSmallInteger('taux_tva');
            $table->unsignedBigInteger('total_ht');
            $table->unsignedBigInteger('tva');
            $table->unsignedBigInteger('timbre');
            $table->unsignedBigInteger('net');
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avoirs');
    }
};
