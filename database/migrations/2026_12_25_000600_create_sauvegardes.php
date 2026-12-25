<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sauvegardes : archives ZIP chiffrées (base + fichiers), manuelles ou automatiques,
 * copiées vers des destinations (dossier, SFTP/FTP, S3, Google Drive, Dropbox, OneDrive)
 * ou récupérées par un PC (jeton).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sauvegarde_reglages', function (Blueprint $table) {
            $table->id();
            $table->string('frequence', 12)->default('quotidienne'); // desactivee | quotidienne | hebdomadaire
            $table->char('heure', 5)->default('02:30');
            $table->unsignedTinyInteger('jour_semaine')->default(1); // 1 = lundi … 7 = dimanche
            $table->unsignedSmallInteger('conservation_locale')->default(14); // archives gardées sur le serveur
            $table->unsignedSmallInteger('conservation_distante_jours')->default(90);
            $table->boolean('inclure_cle')->default(true);
            $table->text('mot_de_passe')->nullable(); // chiffré (APP_KEY)
            $table->timestamps();
        });

        Schema::create('sauvegarde_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12);
            $table->string('nom', 80);
            $table->boolean('actif')->default(true);
            $table->text('config')->nullable(); // chiffré (APP_KEY)
            $table->char('jeton_hash', 64)->nullable()->unique(); // récupération par un PC
            $table->timestamp('derniere_copie_le')->nullable();
            $table->string('dernier_statut', 10)->nullable(); // ok | echec
            $table->string('dernier_message', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('sauvegardes', function (Blueprint $table) {
            $table->id();
            $table->string('fichier', 120)->nullable();
            $table->unsignedBigInteger('taille')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->string('declenchement', 12); // manuelle | automatique
            $table->string('statut', 10)->default('en_cours'); // en_cours | reussie | echec | supprimee
            $table->text('message')->nullable();
            $table->json('contenu')->nullable();
            $table->boolean('chiffree')->default(true);
            $table->timestamp('debut_le')->nullable();
            $table->timestamp('fin_le')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['statut', 'created_at']);
        });

        Schema::create('sauvegarde_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sauvegarde_id')->constrained('sauvegardes')->cascadeOnDelete();
            $table->foreignId('destination_id')->constrained('sauvegarde_destinations')->cascadeOnDelete();
            $table->string('statut', 10); // envoyee | echec | supprimee
            $table->string('id_distant', 500)->nullable();
            $table->string('message', 500)->nullable();
            $table->timestamp('envoyee_le')->nullable();
            $table->timestamps();
            $table->unique(['sauvegarde_id', 'destination_id']);
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('sauvegarde_copies');
        Schema::dropIfExists('sauvegardes');
        Schema::dropIfExists('sauvegarde_destinations');
        Schema::dropIfExists('sauvegarde_reglages');
    }
};
