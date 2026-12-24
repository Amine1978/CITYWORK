<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dossier de domiciliation : catalogue des pièces demandées (réglable), pièces déposées
 * par le client ou le centre, validation, dates de validité et relances.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('personne', 10)->default('morale')->after('identifiant_fiscal'); // morale | physique
            $table->date('dossier_relance_le')->nullable();
        });

        Schema::create('pieces_types', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->string('pour', 10)->default('tous'); // tous | morale | physique
            $table->boolean('obligatoire')->default(true);
            $table->unsignedTinyInteger('validite_mois')->nullable(); // à compter de la date de délivrance
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('dossier_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('piece_type_id')->constrained('pieces_types')->restrictOnDelete();
            $table->string('fichier', 255);
            $table->string('nom_original', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('taille');
            $table->date('delivre_le')->nullable();
            $table->date('expire_le')->nullable();
            $table->string('statut', 12)->default('en_attente'); // en_attente | validee | refusee
            $table->string('motif_refus', 255)->nullable();
            $table->boolean('par_client')->default(false);
            $table->foreignId('depose_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('valide_le')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'piece_type_id']);
            $table->index('statut');
        });

        $now = now();
        $ordre = 0;
        foreach ([
            ['Statuts de la société', 'Statuts signés et enregistrés.', 'morale', true, null],
            ['Extrait du registre national des entreprises (RNE)', 'Extrait récent du RNE.', 'morale', true, 3],
            ['Carte d’identification fiscale', 'Carte portant le matricule fiscal.', 'tous', true, null],
            ['Pièce d’identité du gérant ou de l’exploitant', 'CIN ou passeport en cours de validité.', 'tous', true, null],
            ['Procès-verbal de nomination du gérant', 'Si le gérant n’est pas désigné dans les statuts.', 'morale', false, null],
            ['Annonce au JORT', 'Publication de la constitution ou du transfert du siège.', 'morale', false, null],
            ['Patente ou déclaration d’existence', 'Pour une personne physique exerçant en nom propre.', 'physique', true, null],
        ] as [$nom, $description, $pour, $obligatoire, $validite]) {
            DB::table('pieces_types')->insert([
                'nom' => $nom, 'description' => $description, 'pour' => $pour, 'obligatoire' => $obligatoire,
                'validite_mois' => $validite, 'ordre' => $ordre += 10, 'actif' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('dossier_pieces');
        Schema::dropIfExists('pieces_types');
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['personne', 'dossier_relance_le']);
        });
    }
};
