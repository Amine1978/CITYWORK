<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Double authentification rendue obligatoire, compte par compte (administrateur,
 * comptable) : case cochée par l'administrateur, et point de départ du délai
 * d'activation, posé à la première requête où elle est exigée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('deux_facteurs_obligatoire')->default(false)->after('two_factor_confirmed_at');
            $table->timestamp('deux_facteurs_exige_le')->nullable()->after('deux_facteurs_obligatoire');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['deux_facteurs_obligatoire', 'deux_facteurs_exige_le']);
        });
    }
};
