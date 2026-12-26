<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dépenses : fournisseurs, catégories (compte, budget), dépenses récurrentes, paiements,
 * justificatifs ; mouvements de caisse ; débits des relevés bancaires.
 */
return new class extends Migration
{
    /** Catégories de départ : nom, compte (plan tunisien, modifiable), TVA déductible, compte dans le résultat. */
    private const CATEGORIES = [
        ['Loyer et charges locatives', '613', true, true],
        ['Électricité, eau et gaz', '606', true, true],
        ['Internet et téléphone', '626', true, true],
        ['Entretien et nettoyage', '615', true, true],
        ['Fournitures et consommables', '606', true, true],
        ['Honoraires', '622', true, true],
        ['Salaires', '640', false, true],
        ['Charges sociales', '647', false, true],
        ['Assurances', '616', false, true],
        ['Publicité et communication', '623', true, true],
        ['Frais bancaires', '627', true, true],
        ['Impôts et taxes', '66', false, true],
        ['Équipement et mobilier', '228', true, false],
        ['Autres dépenses', '628', true, true],
    ];

    public function up(): void
    {
        Schema::create('depense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->string('compte', 20);
            $table->boolean('tva_deductible')->default(true);
            $table->boolean('charge')->default(true)->comment('Compte dans le résultat (faux : investissement)');
            $table->unsignedBigInteger('budget_mensuel')->nullable();
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('fournisseurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120)->unique();
            $table->text('matricule_fiscal')->nullable();
            $table->string('compte_comptable', 20)->unique();
            $table->string('contact', 120)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->foreignId('categorie_id')->nullable()->constrained('depense_categories')->nullOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('depense_recurrentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fournisseur_id')->nullable()->constrained('fournisseurs')->restrictOnDelete();
            $table->foreignId('categorie_id')->constrained('depense_categories')->restrictOnDelete();
            $table->string('libelle', 160);
            $table->unsignedBigInteger('total_ht');
            $table->unsignedBigInteger('tva')->default(0);
            $table->unsignedBigInteger('timbre')->default(0);
            $table->boolean('tva_deductible')->default(true);
            $table->unsignedTinyInteger('frequence')->default(1)->comment('En mois : 1, 3, 6 ou 12');
            $table->unsignedTinyInteger('jour')->default(1);
            $table->unsignedSmallInteger('echeance_jours')->default(0);
            $table->char('prochain_mois', 7);
            $table->char('fin_mois', 7)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('depenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fournisseur_id')->nullable()->constrained('fournisseurs')->restrictOnDelete();
            $table->foreignId('categorie_id')->constrained('depense_categories')->restrictOnDelete();
            $table->foreignId('recurrente_id')->nullable()->constrained('depense_recurrentes')->nullOnDelete();
            $table->char('periode', 7)->nullable();
            $table->string('libelle', 160);
            $table->string('numero_piece', 60)->nullable();
            $table->date('date');
            $table->date('echeance');
            $table->unsignedBigInteger('total_ht');
            $table->unsignedBigInteger('tva')->default(0);
            $table->unsignedBigInteger('timbre')->default(0);
            $table->unsignedBigInteger('net');
            $table->boolean('tva_deductible')->default(true);
            $table->unsignedBigInteger('cout')->comment('HT, timbre et TVA non déductible');
            $table->unsignedBigInteger('montant_regle')->default(0);
            $table->string('statut', 12);
            $table->string('note', 500)->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['recurrente_id', 'periode']);
            $table->unique(['fournisseur_id', 'numero_piece']);
            $table->index(['statut', 'echeance']);
            $table->index('date');
        });

        Schema::create('depense_paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depense_id')->constrained('depenses')->restrictOnDelete();
            $table->date('date');
            $table->string('mode', 12);
            $table->unsignedBigInteger('montant');
            $table->string('reference', 60)->nullable();
            $table->string('numero', 30)->nullable();
            $table->string('banque', 60)->nullable();
            $table->date('echeance')->nullable();
            $table->date('rapproche_le')->nullable();
            $table->string('source', 10)->default('manuel');
            $table->unsignedSmallInteger('rs_taux')->nullable();
            $table->string('rs_base', 3)->nullable();
            $table->date('reverse_le')->nullable()->comment('Retenue à la source reversée à l’État');
            $table->string('certificat_tej', 60)->nullable();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['mode', 'date']);
            $table->index('rapproche_le');
        });

        Schema::create('depense_fichiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depense_id')->constrained('depenses')->cascadeOnDelete();
            $table->string('fichier', 255);
            $table->string('nom_original', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('taille');
            $table->foreignId('depose_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('caisse_mouvements', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12)->comment('versement, retrait ou comptage');
            $table->date('date')->index();
            $table->unsignedBigInteger('montant');
            $table->string('note', 160)->nullable();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('releve_lignes', function (Blueprint $table) {
            $table->string('sens', 6)->default('credit')->after('position');
            $table->foreignId('depense_id')->nullable()->after('reglement_id')->constrained('depenses')->nullOnDelete();
            $table->foreignId('depense_paiement_id')->nullable()->after('depense_id')->constrained('depense_paiements')->nullOnDelete();
        });

        $now = now();
        foreach (self::CATEGORIES as $i => [$nom, $compte, $deductible, $charge]) {
            DB::table('depense_categories')->insert([
                'nom' => $nom, 'compte' => $compte, 'tva_deductible' => $deductible, 'charge' => $charge,
                'position' => $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        DB::table('releve_lignes')->where('sens', 'debit')->delete();
        Schema::table('releve_lignes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depense_paiement_id');
            $table->dropConstrainedForeignId('depense_id');
            $table->dropColumn('sens');
        });
        foreach (['caisse_mouvements', 'depense_fichiers', 'depense_paiements', 'depenses', 'depense_recurrentes', 'fournisseurs', 'depense_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
