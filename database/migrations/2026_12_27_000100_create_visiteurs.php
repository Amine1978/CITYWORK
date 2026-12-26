<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des visiteurs : annonce par le client (portail), arrivée et départ enregistrés
 * par l'accueil, badge, avis au client visité. Pièce d'identité et téléphone chiffrés ;
 * fiches anonymisées après la durée de conservation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visiteurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete(); // null : visite du centre
            $table->string('nom', 120);
            $table->string('societe', 120)->nullable();
            $table->text('telephone')->nullable(); // chiffré
            $table->string('piece_type', 10)->nullable(); // cin | passeport | permis | autre
            $table->text('piece_numero')->nullable(); // chiffré
            $table->string('motif', 200)->nullable();
            $table->string('statut', 10)->default('present'); // annonce | present | parti | annule | absent
            $table->dateTime('attendu_le')->nullable();
            $table->dateTime('arrive_le')->nullable();
            $table->dateTime('parti_le')->nullable();
            $table->unsignedSmallInteger('badge')->nullable(); // numéro du jour
            $table->timestamp('notifie_le')->nullable();
            $table->timestamp('anonymise_le')->nullable();
            $table->foreignId('annonce_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('enregistre_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['statut', 'attendu_le']);
            $table->index('arrive_le');
            $table->index(['client_id', 'statut']);
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('visiteurs');
    }
};
