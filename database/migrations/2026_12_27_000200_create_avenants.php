<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avenants aux contrats : modification du prix, du bureau, de la formule, des services
 * mensuels ou de la date de fin, à une date d'effet, avec document signé. Un avenant qui
 * touche la facturation ouvre une nouvelle période du contrat (nouveau contrat lié) ;
 * les services mensuels sont facturés avec la redevance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avenants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrat_id')->constrained()->cascadeOnDelete(); // contrat modifié
            $table->unsignedBigInteger('contrat_origine_id'); // premier contrat de la chaîne d'avenants (numérotation)
            $table->unsignedSmallInteger('numero');
            $table->date('date_effet');
            $table->string('statut', 10)->default('brouillon'); // brouillon | envoye | signe | applique | annule
            // Changements (null : inchangé).
            $table->boolean('change_prix')->default(false);
            $table->unsignedBigInteger('prix_mensuel')->nullable(); // millimes ; null avec change_prix : prix de la formule
            $table->foreignId('formule_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('change_bureau')->default(false);
            $table->foreignId('bureau_id')->nullable()->constrained('bureaux')->nullOnDelete(); // null avec change_bureau : sans bureau
            $table->date('date_fin')->nullable();
            $table->json('services')->nullable(); // nouvelle liste des services mensuels, ou null
            $table->text('clause')->nullable();
            $table->json('avant'); // conditions avant l'avenant (affichage, document)
            $table->foreignId('contrat_resultant_id')->nullable()->constrained('contrats')->nullOnDelete();
            $table->boolean('valide_manuellement')->default(false);
            $table->timestamp('applique_le')->nullable();
            $table->string('erreur', 500)->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('applique_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contrat_origine_id', 'numero']);
            $table->index(['contrat_id', 'statut']);
        });

        Schema::create('contrat_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('designation', 150);
            $table->string('unite', 30)->nullable();
            $table->unsignedSmallInteger('quantite')->default(1);
            $table->unsignedBigInteger('prix_unitaire'); // millimes, HT par mois
            $table->timestamps();
        });

        Schema::table('contrats', function (Blueprint $table) {
            $table->foreignId('issu_avenant_id')->nullable()->after('precedent_id')->constrained('avenants')->nullOnDelete();
        });

        Schema::table('signatures_contrats', function (Blueprint $table) {
            $table->foreignId('avenant_id')->nullable()->after('contrat_id')->constrained('avenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('signatures_contrats', fn (Blueprint $table) => $table->dropConstrainedForeignId('avenant_id'));
        Schema::table('contrats', fn (Blueprint $table) => $table->dropConstrainedForeignId('issu_avenant_id'));
        Schema::dropIfExists('contrat_services');
        Schema::dropIfExists('avenants');
    }
};
