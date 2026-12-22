<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('mode', 12);
            $table->string('reference', 60)->nullable();
            $table->unsignedBigInteger('montant');
            // Chèque ou traite.
            $table->string('numero', 30)->nullable();
            $table->string('banque', 60)->nullable();
            $table->date('echeance')->nullable();
            // Rapprochement bancaire (phase 5).
            $table->date('rapproche_le')->nullable();
            $table->string('source', 12)->default('manuel');
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['date', 'mode']);
            $table->index(['mode', 'rapproche_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reglements');
    }
};
