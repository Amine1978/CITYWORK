<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('occupations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bureau_id')->constrained('bureaux')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contrat_id')->nullable()->constrained()->nullOnDelete();
            // Bornes incluses.
            $table->date('du');
            $table->date('au');
            $table->timestamps();

            $table->index(['bureau_id', 'du', 'au']);
            $table->index(['du', 'au']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occupations');
    }
};
