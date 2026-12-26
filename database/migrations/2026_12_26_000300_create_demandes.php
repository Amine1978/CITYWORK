<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes et incidents des clients (climatisation, internet, ménage, badge…) :
 * catégories avec priorité et délai cible, fil de messages, facturation éventuelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demande_categories', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->string('priorite', 10)->default('normale'); // basse | normale | haute | urgente
            $table->unsignedSmallInteger('delai_heures')->default(24);
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('demandes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('categorie_id')->constrained('demande_categories')->restrictOnDelete();
            $table->string('titre', 150);
            $table->text('description');
            $table->string('lieu', 120)->nullable();
            $table->string('priorite', 10);
            $table->string('statut', 12)->default('nouvelle'); // nouvelle | en_cours | attente | resolue | fermee
            $table->string('origine', 8)->default('accueil'); // portail | accueil
            $table->dateTime('echeance');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('prise_en_charge_le')->nullable();
            $table->timestamp('resolue_le')->nullable();
            $table->timestamp('fermee_le')->nullable();
            $table->unsignedTinyInteger('note')->nullable();
            $table->string('commentaire_note', 500)->nullable();
            $table->foreignId('consommation_id')->nullable()->constrained('consommations')->nullOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['statut', 'echeance']);
            $table->index(['client_id', 'statut']);
        });

        Schema::create('demande_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demande_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('du_client')->default(false);
            $table->boolean('interne')->default(false); // note du personnel, invisible au client
            $table->text('contenu');
            $table->timestamps();
        });

        $now = now();
        $categories = [
            ['Internet, Wi-Fi', 'urgente', 4], ['Électricité, éclairage', 'haute', 8], ['Climatisation, chauffage', 'haute', 8],
            ['Badge, clés, accès', 'haute', 8], ['Ménage, propreté', 'normale', 24], ['Imprimante, copieur', 'normale', 24],
            ['Mobilier, équipement', 'normale', 48], ['Plomberie, sanitaires', 'haute', 8], ['Autre demande', 'normale', 48],
        ];
        foreach ($categories as $i => [$nom, $priorite, $heures]) {
            DB::table('demande_categories')->insert(['nom' => $nom, 'priorite' => $priorite, 'delai_heures' => $heures, 'position' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('demande_messages');
        Schema::dropIfExists('demandes');
        Schema::dropIfExists('demande_categories');
    }
};
