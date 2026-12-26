<?php

namespace App\Services\Depenses;

use App\Enums\ModeReglement;
use App\Models\CaisseMouvement;
use App\Models\DepensePaiement;
use App\Models\DepotMouvement;
use App\Models\Reglement;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Caisse (espèces) : règlements et dépôts de garantie reçus, dépenses payées, versements et
 * retraits, avec le solde après chaque mouvement. Un comptage fixe le solde de fin de journée ;
 * le solde se calcule à partir du dernier comptage.
 *
 * @phpstan-type Mouvement array{date: CarbonImmutable, type: string, libelle: string, lien: string|null, entree: int, sortie: int, solde: int, ecart: int|null, id: int|null}
 */
final class Caisse
{
    public function soldeAu(CarbonImmutable $date): int
    {
        $comptage = CaisseMouvement::query()->where('type', CaisseMouvement::COMPTAGE)->where('date', '<=', $date->toDateString())
            ->orderByDesc('date')->orderByDesc('id')->first();
        $du = $comptage?->date->addDay();
        if ($du !== null && $du->greaterThan($date)) {
            return $comptage->montant->millimes;
        }
        $bornes = fn ($q) => $q->where('date', '<=', $date->toDateString())->when($du, fn ($w) => $w->where('date', '>=', $du?->toDateString()));
        $especes = ModeReglement::Especes->value;
        $solde = (int) $bornes(Reglement::query()->where('mode', $especes))->sum('montant')
            - (int) $bornes(DepensePaiement::query()->where('mode', $especes))->sum('montant')
            + (int) $bornes(DepotMouvement::query()->where('mode', $especes)->where('type', DepotMouvement::ENCAISSEMENT))->sum('montant')
            - (int) $bornes(DepotMouvement::query()->where('mode', $especes)->whereIn('type', [DepotMouvement::REMBOURSEMENT, DepotMouvement::TROP_PERCU]))->sum('montant')
            + (int) $bornes(CaisseMouvement::query()->where('type', CaisseMouvement::RETRAIT))->sum('montant')
            - (int) $bornes(CaisseMouvement::query()->where('type', CaisseMouvement::VERSEMENT))->sum('montant');

        return ($comptage->montant->millimes ?? 0) + $solde;
    }

    /**
     * @return array{debut: Money, fin: Money, entrees: Money, sorties: Money, mouvements: list<Mouvement>}
     */
    public function periode(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $entre = [$du->toDateString(), $au->toDateString()];
        $especes = ModeReglement::Especes->value;
        $lignes = [];
        $ajouter = function (CarbonImmutable $date, string $type, string $libelle, ?string $lien, int $entree, int $sortie, ?int $id = null) use (&$lignes): void {
            $lignes[] = ['date' => $date, 'type' => $type, 'libelle' => $libelle, 'lien' => $lien, 'entree' => $entree, 'sortie' => $sortie, 'solde' => 0, 'ecart' => null, 'id' => $id];
        };

        foreach (Reglement::query()->where('mode', $especes)->whereBetween('date', $entre)->with(['facture:id,numero,client_id', 'facture.client:id,raison_sociale'])->orderBy('id')->get() as $r) {
            $ajouter($r->date, 'reglement', $r->facture->numero.' – '.$r->facture->client->raison_sociale, route('factures.show', $r->facture_id), $r->montant->millimes, 0);
        }
        foreach (DepotMouvement::query()->where('mode', $especes)->whereIn('type', [DepotMouvement::ENCAISSEMENT, DepotMouvement::REMBOURSEMENT, DepotMouvement::TROP_PERCU])
            ->whereBetween('date', $entre)->with('depot.client:id,raison_sociale')->orderBy('id')->get() as $m) {
            $recu = $m->type === DepotMouvement::ENCAISSEMENT;
            $ajouter($m->date, 'depot', __('comptabilite.labels.depot_'.$m->type, ['client' => $m->depot->client->raison_sociale]), null,
                $recu ? $m->montant->millimes : 0, $recu ? 0 : $m->montant->millimes);
        }
        foreach (DepensePaiement::query()->where('mode', $especes)->whereBetween('date', $entre)->with('depense.fournisseur:id,nom')->orderBy('id')->get() as $p) {
            $libelle = $p->depense->fournisseur ? $p->depense->fournisseur->nom.' – '.$p->depense->libelle : $p->depense->libelle;
            $ajouter($p->date, 'depense', $libelle, route('depenses.show', $p->depense_id), 0, $p->montant->millimes);
        }
        // Un comptage clôt la journée : après les autres mouvements du jour.
        foreach (CaisseMouvement::query()->whereBetween('date', $entre)->orderByRaw('type = ?', [CaisseMouvement::COMPTAGE])->orderBy('id')->get() as $m) {
            $ajouter($m->date, $m->type, $m->note ?? __('depenses.caisse.types.'.$m->type), null,
                $m->type === CaisseMouvement::RETRAIT ? $m->montant->millimes : ($m->type === CaisseMouvement::COMPTAGE ? $m->montant->millimes : 0),
                $m->type === CaisseMouvement::VERSEMENT ? $m->montant->millimes : 0, $m->id);
        }
        usort($lignes, fn (array $a, array $b) => [$a['date']->toDateString(), $a['type'] === CaisseMouvement::COMPTAGE] <=> [$b['date']->toDateString(), $b['type'] === CaisseMouvement::COMPTAGE]);

        $debut = $solde = $this->soldeAu($du->subDay());
        $entrees = $sorties = 0;
        foreach ($lignes as $i => $l) {
            if ($l['type'] === CaisseMouvement::COMPTAGE) {
                $lignes[$i]['ecart'] = $l['entree'] - $solde;
                $solde = $l['entree'];
                $lignes[$i]['entree'] = 0;
            } else {
                $solde += $l['entree'] - $l['sortie'];
                $entrees += $l['entree'];
                $sorties += $l['sortie'];
            }
            $lignes[$i]['solde'] = $solde;
        }

        return ['debut' => Money::ofMillimes($debut), 'fin' => Money::ofMillimes($solde), 'entrees' => Money::ofMillimes($entrees),
            'sorties' => Money::ofMillimes($sorties), 'mouvements' => $lignes];
    }
}
