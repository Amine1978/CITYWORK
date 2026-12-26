<?php

namespace App\Actions\Contrats;

use App\Enums\StatutContrat;
use App\Exceptions\BureauIndisponible;
use App\Models\Contrat;
use App\Services\Reservations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * « Renouveler 12 mois » : nouveau contrat à la suite du précédent (ou à partir
 * d'aujourd'hui s'il a expiré), prix majoré de la majoration annuelle de la formule
 * (cumulative), même bureau si possible. Les factures émises ne sont pas touchées.
 */
class RenouvelerContrat
{
    public const DUREE_MOIS = 12;

    public function __construct(private readonly Reservations $reservations) {}

    /**
     * Période et prix du futur contrat, sans rien enregistrer.
     *
     * @return array{debut: CarbonImmutable, fin: CarbonImmutable, prix: Money|null, prix_effectif: Money}
     */
    public function apercu(Contrat $contrat, ?CarbonImmutable $aujourdhui = null): array
    {
        $aujourdhui = ($aujourdhui ?? CarbonImmutable::today())->startOfDay();

        // Bornes incluses : le nouveau contrat commence le lendemain de la fin du précédent.
        $debut = $contrat->date_fin->greaterThanOrEqualTo($aujourdhui) ? $contrat->date_fin->addDay() : $aujourdhui;
        $fin = $debut->addMonthsNoOverflow(self::DUREE_MOIS)->subDay();

        // Majoration cumulative : elle s'applique au prix effectif du contrat précédent.
        $majoration = $contrat->formule->majoration;
        $prix = $majoration > 0 ? $contrat->prixMensuelEffectif()->increaseBy($majoration) : $contrat->prix_mensuel;

        return [
            'debut' => $debut,
            'fin' => $fin,
            'prix' => $prix,
            'prix_effectif' => $prix ?? $contrat->formule->equivalentMensuel(),
        ];
    }

    public function handle(Contrat $contrat, ?CarbonImmutable $aujourdhui = null): Renouvellement
    {
        if (! $contrat->estRenouvelable()) {
            throw new DomainException(__('contrats.errors.deja_renouvele'));
        }

        $contrat->loadMissing(['formule', 'bureau', 'client']);
        ['debut' => $debut, 'fin' => $fin, 'prix' => $prix] = $this->apercu($contrat, $aujourdhui);

        return DB::transaction(function () use ($contrat, $debut, $fin, $prix) {
            // Deux clics simultanés ne doivent pas créer deux renouvellements.
            $verrou = Contrat::query()->whereKey($contrat->id)->lockForUpdate()->firstOrFail();
            if (! $verrou->estRenouvelable()) {
                throw new DomainException(__('contrats.errors.deja_renouvele'));
            }

            $nouveau = Contrat::query()->create([
                'client_id' => $contrat->client_id,
                'formule_id' => $contrat->formule_id,
                'bureau_id' => null,
                'date_debut' => $debut->toDateString(),
                'date_fin' => $fin->toDateString(),
                'prix_mensuel' => $prix,
                'precedent_id' => $contrat->id,
            ]);
            $contrat->update(['statut' => StatutContrat::Renouvele]);
            // Services mensuels repris tels quels (la majoration ne porte que sur la redevance).
            foreach ($contrat->services()->get() as $s) {
                $nouveau->services()->create(['prix_unitaire' => $s->prix_unitaire] + array_diff_key($s->enTableau(), ['prix_unitaire' => 1]));
            }

            $avertissement = null;
            if ($contrat->bureau) {
                try {
                    $this->reservations->reserver($contrat->bureau, $contrat->client, $debut, $fin, $nouveau);
                    $nouveau->update(['bureau_id' => $contrat->bureau->id]);
                } catch (BureauIndisponible $e) {
                    $avertissement = __('contrats.renew_bureau_conflict', ['message' => $e->getMessage()]);
                }
            }

            activity('contrats')->performedOn($nouveau)->causedBy(auth()->user())
                ->withProperties(['precedent' => $contrat->id, 'prix_mensuel' => $prix?->millimes])
                ->log('Contrat renouvelé');

            return new Renouvellement($nouveau->refresh(), $avertissement);
        });
    }
}
