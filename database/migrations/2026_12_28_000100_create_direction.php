<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tableau de bord de direction : activité et formule de chaque ligne de facture (analyse
 * du chiffre d'affaires), objectifs mensuels et journal des rapports envoyés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facture_lignes', function (Blueprint $table) {
            // Classement figé à l'émission ; sans effet sur la pièce elle-même.
            $table->string('activite', 14)->nullable()->after('designation')->index();
            $table->foreignId('formule_id')->nullable()->after('activite')->constrained()->nullOnDelete();
        });

        Schema::create('objectifs', function (Blueprint $table) {
            $table->id();
            $table->char('mois', 7)->unique();
            $table->unsignedBigInteger('ca_ht')->nullable(); // millimes
            $table->unsignedTinyInteger('occupation')->nullable(); // %
            $table->unsignedSmallInteger('nouveaux_clients')->nullable();
            $table->timestamps();
        });

        Schema::create('rapports_envois', function (Blueprint $table) {
            $table->id();
            $table->char('mois', 7);
            $table->boolean('automatique')->default(false);
            $table->text('destinataires'); // chiffré
            $table->string('statut', 10)->default('en_attente'); // en_attente | envoye | echec
            $table->string('erreur', 250)->nullable();
            $table->timestamp('envoye_le')->nullable();
            $table->foreignId('demande_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['mois', 'automatique']);
        });

        $this->classerLignesExistantes();
        (new RolesAndPermissionsSeeder)->run();
    }

    /**
     * Lignes déjà émises : première ligne d'un abonnement = redevance du contrat ; les
     * suivantes sont des redevances si elles commencent par le nom d'une formule, sinon des
     * services. Un devis suit sa formule.
     */
    private function classerLignesExistantes(): void
    {
        $formules = DB::table('formules')->get(['id', 'nom', 'reserve_bureau'])
            ->sortByDesc(fn ($f) => mb_strlen($f->nom));
        $activite = function (?int $id) use ($formules): string {
            $f = $id !== null ? $formules->firstWhere('id', $id) : null;
            $nom = mb_strtolower((string) $f?->nom);

            return match (true) {
                $f === null => 'services',
                (bool) $f->reserve_bureau => 'bureaux',
                str_contains($nom, 'domicil') => 'domiciliation',
                str_contains($nom, 'salle') => 'salles',
                default => 'flex',
            };
        };

        DB::table('facture_lignes')->join('factures', 'factures.id', '=', 'facture_lignes.facture_id')
            ->leftJoin('contrats', 'contrats.id', '=', 'factures.contrat_id')
            ->leftJoin('devis', 'devis.id', '=', 'factures.devis_id')
            ->select(['facture_lignes.id', 'facture_lignes.position', 'facture_lignes.designation', 'factures.type',
                'contrats.formule_id as contrat_formule', 'devis.formule_id as devis_formule'])
            ->chunkById(500, function ($lignes) use ($formules, $activite) {
                foreach ($lignes as $l) {
                    $formule = match ($l->type) {
                        'devis' => $l->devis_formule,
                        'abonnement' => $formules->first(fn ($f) => str_starts_with($l->designation, $f->nom.' – '))->id
                            ?? ((int) $l->position === 1 ? $l->contrat_formule : null),
                        default => null,
                    };
                    DB::table('facture_lignes')->where('id', $l->id)->update([
                        'formule_id' => $formule,
                        'activite' => match ($l->type) {
                            'salle' => 'salles',
                            'carnet' => 'flex',
                            default => $activite($formule !== null ? (int) $formule : null),
                        },
                    ]);
                }
            }, 'facture_lignes.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('rapports_envois');
        Schema::dropIfExists('objectifs');
        Schema::table('facture_lignes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('formule_id');
            $table->dropIndex(['activite']);
            $table->dropColumn('activite');
        });
    }
};
