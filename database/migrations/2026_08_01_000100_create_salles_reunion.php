<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salles', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->unsignedSmallInteger('capacite')->default(6);
            $table->string('equipements', 255)->nullable();
            $table->unsignedBigInteger('tarif_demi_journee')->default(0); // millimes HT
            $table->unsignedBigInteger('tarif_journee')->default(0);      // millimes HT
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('reservations_salles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained('salles')->restrictOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->date('date');
            $table->string('creneau', 12); // matin, apres_midi, journee
            $table->string('objet', 160)->nullable();
            $table->unsignedSmallInteger('participants')->nullable();
            $table->unsignedBigInteger('prix_ht');                         // tarif du créneau
            $table->unsignedTinyInteger('demi_journees_incluses')->default(0); // décomptées du forfait
            $table->unsignedBigInteger('montant_ht');                      // à facturer
            $table->string('origine', 10)->default('accueil');            // accueil, portail
            $table->foreignId('facture_id')->nullable()->constrained('factures')->nullOnDelete();
            $table->timestamp('annulee_le')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['salle_id', 'date']);
            $table->index(['client_id', 'date']);
        });

        Schema::table('formules', function (Blueprint $table) {
            // Demi-journées de salle de réunion incluses chaque mois (une journée en compte deux).
            $table->unsignedTinyInteger('demi_journees_incluses')->default(0)->after('reserve_bureau');
        });

        Schema::table('clients', function (Blueprint $table) {
            // Client « passager » : visiteur externe créé pour louer une salle, sans contrat.
            $table->boolean('passager')->default(false)->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('passager'));
        Schema::table('formules', fn (Blueprint $table) => $table->dropColumn('demi_journees_incluses'));
        Schema::dropIfExists('reservations_salles');
        Schema::dropIfExists('salles');
    }
};
