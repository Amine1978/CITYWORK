<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courriers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->date('recu_le');
            $table->string('expediteur', 120)->nullable();
            $table->string('statut', 8)->default('recu');
            $table->date('remis_le')->nullable();
            $table->timestamp('notifie_le')->nullable();
            $table->timestamps();

            $table->index(['statut', 'recu_le']);
            $table->index(['client_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriers');
    }
};
