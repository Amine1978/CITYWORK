<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Résiliation des contrats (préavis, date de sortie, demande depuis le portail) et dépôts
 * de garantie (caution en mois selon la formule, encaissements, imputations, remboursement),
 * avoirs partiels (mois facturés au-delà de la sortie).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formules', function (Blueprint $table) {
            $table->unsignedTinyInteger('caution_mois')->default(0)->after('reserve_bureau');
        });

        Schema::table('contrats', function (Blueprint $table) {
            $table->date('date_fin_initiale')->nullable()->after('date_fin');
            $table->string('resiliation_statut', 10)->nullable(); // demandee | refusee | effectuee
            $table->date('resiliation_demandee_le')->nullable();
            $table->date('resiliation_souhaitee')->nullable();
            $table->boolean('resiliation_par_client')->default(false);
            $table->string('resiliation_motif', 255)->nullable();
            $table->string('resiliation_refus', 255)->nullable();
            $table->date('resilie_le')->nullable();
            $table->foreignId('resilie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->index('resiliation_statut');
        });

        Schema::create('depots_garantie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contrat_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('montant'); // montant demandé (millimes)
            $table->string('statut', 10)->default('attendu'); // attendu | encaisse | solde
            $table->date('solde_le')->nullable();
            $table->timestamps();
            $table->index(['statut', 'client_id']);
        });

        Schema::create('depot_mouvements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depot_id')->constrained('depots_garantie')->cascadeOnDelete();
            $table->string('type', 14); // encaissement | imputation | remboursement
            $table->date('date');
            $table->unsignedBigInteger('montant');
            $table->string('mode', 12)->nullable();
            $table->string('numero', 30)->nullable();
            $table->string('banque', 60)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignId('facture_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reglement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'date']);
        });

        Schema::table('avoirs', function (Blueprint $table) {
            $table->boolean('partiel')->default(false);
            $table->string('designation', 1000)->nullable();
            $table->unsignedBigInteger('a_rembourser')->default(0); // trop-perçu à rendre au client
            $table->date('rembourse_le')->nullable();
        });

        Schema::table('factures', function (Blueprint $table) {
            $table->unsignedBigInteger('montant_credite')->default(0)->after('montant_regle');
        });
    }

    public function down(): void
    {
        Schema::table('factures', fn (Blueprint $t) => $t->dropColumn('montant_credite'));
        Schema::table('avoirs', fn (Blueprint $t) => $t->dropColumn(['partiel', 'designation', 'a_rembourser', 'rembourse_le']));
        Schema::dropIfExists('depot_mouvements');
        Schema::dropIfExists('depots_garantie');
        Schema::table('contrats', function (Blueprint $table) {
            $table->dropIndex(['resiliation_statut']);
            $table->dropConstrainedForeignId('resilie_par');
            $table->dropColumn(['date_fin_initiale', 'resiliation_statut', 'resiliation_demandee_le', 'resiliation_souhaitee', 'resiliation_par_client', 'resiliation_motif', 'resiliation_refus', 'resilie_le']);
        });
        Schema::table('formules', fn (Blueprint $t) => $t->dropColumn('caution_mois'));
    }
};
