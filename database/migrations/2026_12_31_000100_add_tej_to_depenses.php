<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Retenue habituelle du fournisseur, prévue sur la dépense, puis opérée au paiement.
        foreach (['fournisseurs', 'depenses'] as $nom) {
            Schema::table($nom, function (Blueprint $table) {
                $table->unsignedSmallInteger('rs_taux')->nullable();
                $table->string('rs_base', 3)->nullable();
                $table->string('rs_code', 12)->nullable()->comment('Nature de l’opération TEJ');
            });
        }
        Schema::table('fournisseurs', function (Blueprint $table) {
            $table->string('personne', 2)->nullable()->comment('PM ou PP');
            $table->text('date_naissance')->nullable()->comment('Chiffrée ; exigée avec une CIN');
        });
        Schema::table('depense_paiements', function (Blueprint $table) {
            $table->string('rs_code', 12)->nullable()->after('rs_base');
        });
        Schema::create('declarations_tej', function (Blueprint $table) {
            $table->id();
            $table->string('mois', 7)->index();
            $table->unsignedTinyInteger('acte')->comment('0 initiale, 1 rectificative');
            $table->string('fichier', 60);
            $table->longText('xml')->comment('Chiffré');
            $table->unsignedInteger('nombre');
            $table->unsignedBigInteger('montant');
            $table->json('mouvements')->comment('Références ajoutées, modifiées, annulées');
            $table->json('etat')->comment('Référence → empreinte des certificats après ce dépôt');
            $table->date('depose_le')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('declarations_tej');
        Schema::table('depense_paiements', fn (Blueprint $table) => $table->dropColumn('rs_code'));
        Schema::table('fournisseurs', fn (Blueprint $table) => $table->dropColumn(['personne', 'date_naissance']));
        foreach (['fournisseurs', 'depenses'] as $nom) {
            Schema::table($nom, fn (Blueprint $table) => $table->dropColumn(['rs_taux', 'rs_base', 'rs_code']));
        }
    }
};
