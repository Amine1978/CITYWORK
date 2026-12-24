<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Droits par utilisateur : droits retirés par rapport au rôle (les droits ajoutés sont des
 * permissions directes Spatie). Crée aussi les nouveaux droits des actions sensibles et met
 * à jour les droits des rôles (mêmes accès qu'avant pour chaque rôle).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('permissions_retirees')->nullable()->after('client_id');
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('permissions_retirees');
        });
    }
};
