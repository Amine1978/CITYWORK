<?php

namespace App\Services;

use App\Enums\TypeDocument;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Numéros de pièces sans trou ni doublon : FA-2026-0001, DV-2026-0001, AV-2026-0001.
 *
 * Le compteur (type, année) est verrouillé (SELECT … FOR UPDATE) jusqu'à la fin de la
 * transaction appelante : si la création de la pièce échoue, l'incrément est annulé
 * avec elle et le numéro n'est pas perdu.
 *
 * Le compteur d'une nouvelle année est créé à part, sur une connexion validée aussitôt :
 * deux « INSERT IGNORE » concurrents dans des transactions ouvertes s'interbloquent
 * (MySQL, erreur 1213). Un compteur créé à zéro ne consomme aucun numéro.
 */
class Numerotation
{
    public function suivant(TypeDocument $type, CarbonInterface $date): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La numérotation doit être appelée dans la transaction qui crée la pièce.');
        }

        $annee = (int) $date->format('Y');
        $now = now();

        // Lecture sans verrou d'abord : verrouiller une ligne absente poserait un verrou
        // d'intervalle qui bloquerait la création du compteur.
        $existe = DB::table('document_sequences')->where('type', $type->value)->where('annee', $annee)->exists();
        if (! $existe) {
            $this->creerCompteur($type, $annee);
        }

        $sequence = DB::table('document_sequences')
            ->where('type', $type->value)->where('annee', $annee)
            ->lockForUpdate()->first();

        $numero = (int) $sequence->dernier_numero + 1;

        DB::table('document_sequences')->where('id', $sequence->id)
            ->update(['dernier_numero' => $numero, 'updated_at' => $now]);

        return sprintf('%s-%d-%04d', $type->prefixe(), $annee, $numero);
    }

    /**
     * Crée le compteur à zéro hors de la transaction en cours (ignoré s'il existe déjà).
     */
    private function creerCompteur(TypeDocument $type, int $annee): void
    {
        $defaut = DB::getDefaultConnection();
        $autonome = $defaut.'_compteurs';
        if (config("database.connections.{$autonome}") === null) {
            config(["database.connections.{$autonome}" => config("database.connections.{$defaut}")]);
        }

        DB::connection($autonome)->table('document_sequences')->insertOrIgnore([
            'type' => $type->value, 'annee' => $annee, 'dernier_numero' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
