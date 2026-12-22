<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('raison_sociale', 160)->index();
            $table->string('contact', 120)->nullable();
            // Matricule fiscal ou CIN, chiffré au repos (cast encrypted).
            $table->text('identifiant_fiscal')->nullable();
            $table->string('compte_comptable', 12)->unique();
            $table->string('adresse', 255)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
