<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Services facturables à l'unité (impression, photocopies, nettoyage, pause café…) et
 * consommations des clients, ajoutées à la pièce d'abonnement du mois ou facturées seules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->string('unite', 12);
            $table->unsignedBigInteger('prix_unitaire'); // HT, en millimes
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('consommations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedInteger('quantite');
            // Prix et libellé figés à la saisie : un changement du catalogue ne les modifie pas.
            $table->string('designation', 80);
            $table->string('unite', 12);
            $table->unsignedBigInteger('prix_unitaire');
            $table->string('note', 255)->nullable();
            $table->foreignId('facture_id')->nullable()->constrained('factures')->restrictOnDelete();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'facture_id', 'date']);
            $table->index('date');
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('consommations');
        Schema::dropIfExists('services');
    }
};
