<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formules', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            // Prix HT en millimes, saisi pour la période ci-dessous.
            $table->unsignedBigInteger('prix');
            $table->string('periode', 12)->default('mois');
            // Majoration annuelle en centièmes de pour cent (500 = 5 %).
            $table->unsignedSmallInteger('majoration')->default(0);
            $table->boolean('reserve_bureau')->default(false);
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formules');
    }
};
