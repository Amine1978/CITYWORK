<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations_salles', function (Blueprint $table) {
            // Réservation sur une période : une ligne par jour, reliées par le même groupe.
            $table->uuid('groupe')->nullable()->after('client_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('reservations_salles', function (Blueprint $table) {
            $table->dropIndex(['groupe']);
            $table->dropColumn('groupe');
        });
    }
};
