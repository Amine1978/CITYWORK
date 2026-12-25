<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Carnets flex : journées de coworking prépayées (et demi-journées de salle de réunion),
 * facturés à l'achat, actifs au paiement, décomptés à chaque passage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carnets_types', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->unsignedSmallInteger('journees');
            $table->unsignedSmallInteger('demi_journees_salle')->default(0);
            $table->unsignedBigInteger('prix'); // HT, en millimes
            $table->unsignedTinyInteger('validite_mois');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('carnets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('carnet_type_id')->nullable()->constrained('carnets_types')->nullOnDelete();
            // Contenu et prix figés à la vente : un changement du modèle ne les modifie pas.
            $table->string('nom', 80);
            $table->unsignedSmallInteger('journees');
            $table->unsignedSmallInteger('demi_journees_salle')->default(0);
            $table->unsignedBigInteger('prix_ht');
            $table->unsignedTinyInteger('validite_mois');
            $table->boolean('offert')->default(false);
            $table->foreignId('facture_id')->nullable()->constrained('factures')->restrictOnDelete();
            $table->date('active_le')->nullable();
            $table->date('expire_le')->nullable();
            $table->dateTime('annule_le')->nullable();
            $table->date('rappel_envoye_le')->nullable();
            $table->foreignId('vendu_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'expire_le']);
        });

        Schema::create('carnet_passages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carnet_id')->constrained('carnets')->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // journee | salle
            $table->date('date');
            $table->unsignedTinyInteger('quantite')->default(1); // journées ou demi-journées
            $table->foreignId('reservation_salle_id')->nullable()->constrained('reservations_salles')->nullOnDelete();
            $table->string('origine', 10)->default('accueil'); // accueil | portail
            $table->dateTime('arrive_a')->nullable();
            $table->dateTime('annule_le')->nullable();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'date']);
            $table->index(['date', 'type']);
        });

        Schema::table('reservations_salles', function (Blueprint $table) {
            // Demi-journées prises sur un carnet flex (en plus du forfait de la formule).
            $table->unsignedTinyInteger('demi_journees_carnet')->default(0)->after('demi_journees_incluses');
        });

        $now = now();
        DB::table('carnets_types')->insert([
            ['nom' => 'Carnet 10 journées', 'journees' => 10, 'demi_journees_salle' => 0, 'prix' => 250_000, 'validite_mois' => 3, 'actif' => true, 'created_at' => $now, 'updated_at' => $now],
            ['nom' => 'Carnet 20 journées + salle', 'journees' => 20, 'demi_journees_salle' => 4, 'prix' => 450_000, 'validite_mois' => 6, 'actif' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('reservations_salles', function (Blueprint $table) {
            $table->dropColumn('demi_journees_carnet');
        });
        Schema::dropIfExists('carnet_passages');
        Schema::dropIfExists('carnets');
        Schema::dropIfExists('carnets_types');
    }
};
