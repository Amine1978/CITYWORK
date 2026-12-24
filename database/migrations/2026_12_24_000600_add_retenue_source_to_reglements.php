<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retenue à la source, mode de règlement : taux appliqué (centièmes de %) et base
 * (TTC hors timbre, ou TVA), date de réception du certificat ; taux proposés au centre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reglements', function (Blueprint $table) {
            $table->unsignedSmallInteger('rs_taux')->nullable()->after('echeance');
            $table->string('rs_base', 3)->nullable()->after('rs_taux');
            $table->date('certificat_recu_le')->nullable()->after('rs_base');
            $table->index(['mode', 'certificat_recu_le']);
        });

        Schema::table('centre', function (Blueprint $table) {
            $table->json('retenues')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reglements', function (Blueprint $table) {
            $table->dropIndex(['mode', 'certificat_recu_le']);
            $table->dropColumn(['rs_taux', 'rs_base', 'certificat_recu_le']);
        });
        Schema::table('centre', function (Blueprint $table) {
            $table->dropColumn('retenues');
        });
    }
};
