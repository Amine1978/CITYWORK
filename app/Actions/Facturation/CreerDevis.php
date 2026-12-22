<?php

namespace App\Actions\Facturation;

use App\Enums\Periode;
use App\Enums\TypeDocument;
use App\Models\Client;
use App\Models\Devis;
use App\Models\Formule;
use App\Services\Numerotation;
use App\Support\Fmt;
use App\Support\Money;
use App\Support\Totaux;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Crée un devis numéroté DV-AAAA-NNNN, valable 30 jours.
 */
class CreerDevis
{
    public function __construct(private readonly Numerotation $numerotation) {}

    /**
     * Quantité proposée : nombre de jours pour une formule à la journée, sinon nombre
     * de mois de la période (bornes incluses, un demi-mois ou plus compte pour un mois).
     */
    public static function quantite(Formule $formule, CarbonImmutable $du, CarbonImmutable $au): int
    {
        if ($formule->periode === Periode::Jour) {
            return max(1, (int) $du->diffInDays($au) + 1);
        }

        $finExclue = $au->addDay();
        $mois = ($finExclue->year - $du->year) * 12 + ($finExclue->month - $du->month);
        if ($du->addMonthsNoOverflow($mois)->greaterThan($finExclue)) {
            $mois--;
        }
        $reste = (int) $du->addMonthsNoOverflow($mois)->diffInDays($finExclue);

        return max(1, $mois + ($reste * 2 >= 30 ? 1 : 0));
    }

    /**
     * Unité et prix unitaire proposés : prix du jour pour une formule à la journée ;
     * sinon le prix mensuel du contrat du client s'il a déjà cette formule, à défaut
     * l'équivalent mensuel de la formule.
     *
     * @return array{unite: string, prix: Money}
     */
    public static function tarif(Formule $formule, ?Client $client = null): array
    {
        if ($formule->periode === Periode::Jour) {
            return ['unite' => 'jour', 'prix' => $formule->prix];
        }

        $contrat = $client?->contratCourant;
        if ($contrat && $contrat->formule_id === $formule->id) {
            return ['unite' => 'mois', 'prix' => $contrat->prixMensuelEffectif()];
        }

        return ['unite' => 'mois', 'prix' => $formule->equivalentMensuel()];
    }

    public function handle(Client $client, Formule $formule, CarbonImmutable $du, CarbonImmutable $au, int $quantite, Money $prixUnitaire, string $unite = 'mois'): Devis
    {
        return DB::transaction(function () use ($client, $formule, $du, $au, $quantite, $prixUnitaire, $unite) {
            $date = CarbonImmutable::today();
            $montant = $prixUnitaire->times($quantite);
            $totaux = Totaux::calculer([$montant]);

            $devis = Devis::query()->create([
                'numero' => $this->numerotation->suivant(TypeDocument::Devis, $date),
                'client_id' => $client->id,
                'formule_id' => $formule->id,
                'date' => $date,
                'valable_jusqu_au' => $date->addDays((int) config('citywork.devis_validite_jours')),
                'periode_du' => $du,
                'periode_au' => $au,
                'cree_par' => auth()->id(),
            ] + $totaux->colonnes());

            $devis->lignes()->create([
                'position' => 1,
                'designation' => __('devis.line', ['formule' => $formule->nom, 'du' => Fmt::date($du), 'au' => Fmt::date($au)]),
                'quantite' => $quantite,
                'unite' => $unite,
                'prix_unitaire' => $prixUnitaire,
                'montant' => $montant,
            ]);

            return $devis;
        });
    }
}
