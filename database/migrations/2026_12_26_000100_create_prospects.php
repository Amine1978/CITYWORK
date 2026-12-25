<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prospects et visites : fiches de prospects (étapes en colonnes), activités et tâches de
 * relance, visites des locaux, devis adressés à un prospect avant qu'il devienne client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120); // personne à contacter
            $table->string('societe', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('source', 20);
            $table->foreignId('formule_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('postes')->nullable();
            $table->date('date_souhaitee')->nullable();
            $table->unsignedBigInteger('budget')->nullable(); // millimes HT par mois
            $table->text('besoin')->nullable();
            $table->string('etape', 16)->default('nouveau');
            $table->unsignedInteger('position')->default(0);
            $table->string('motif_perte', 20)->nullable();
            $table->string('commentaire_perte', 255)->nullable();
            $table->foreignId('conseiller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('gagne_le')->nullable();
            $table->timestamp('perdu_le')->nullable();
            $table->boolean('consentement')->default(false);
            $table->string('ip', 45)->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['etape', 'position']);
            $table->index('email');
            $table->index('telephone');
        });

        Schema::create('prospect_activites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // note | appel | email | tache | etape | visite | devis | formulaire
            $table->text('contenu');
            $table->dateTime('echeance')->nullable(); // tâche de relance
            $table->timestamp('faite_le')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'faite_le', 'echeance']);
        });

        Schema::create('visites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->dateTime('debut');
            $table->unsignedSmallInteger('duree_minutes')->default(30);
            $table->foreignId('conseiller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('statut', 10)->default('prevue'); // prevue | faite | absent | annulee
            $table->text('compte_rendu')->nullable();
            $table->timestamp('confirmation_envoyee_le')->nullable();
            $table->timestamp('rappel_envoye_le')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['statut', 'debut']);
        });

        Schema::table('devis', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->change();
            $table->foreignId('prospect_id')->nullable()->after('client_id')->constrained()->restrictOnDelete();
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('devis', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prospect_id');
        });
        Schema::dropIfExists('visites');
        Schema::dropIfExists('prospect_activites');
        Schema::dropIfExists('prospects');
    }
};
