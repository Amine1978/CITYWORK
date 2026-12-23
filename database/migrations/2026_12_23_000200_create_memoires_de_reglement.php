<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            // Mémoire de règlement (MR-AAAA-NNNN) émis avant la facture : la même ligne
            // devient facture (FA-…) à l'édition et garde le numéro et la date du mémoire.
            $table->string('nature', 8)->default('facture')->after('numero')->index();
            $table->string('memoire_numero', 20)->nullable()->unique()->after('nature');
            $table->date('memoire_date')->nullable()->after('memoire_numero');
            $table->string('motif_annulation', 255)->nullable()->after('statut');
        });

        Schema::table('centre', function (Blueprint $table) {
            // null : valeur de config('citywork.facturation.memoire').
            $table->boolean('facturation_memoire')->nullable()->after('modele_facture');
        });
    }

    public function down(): void
    {
        Schema::table('centre', fn (Blueprint $table) => $table->dropColumn('facturation_memoire'));
        Schema::table('factures', function (Blueprint $table) {
            $table->dropUnique(['memoire_numero']);
            $table->dropIndex(['nature']);
            $table->dropColumn(['nature', 'memoire_numero', 'memoire_date', 'motif_annulation']);
        });
    }
};
