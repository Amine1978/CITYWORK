<?php

namespace App\Actions\Facturation;

use App\Enums\TypeFacture;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * « Facturer tous les abonnements du mois » et « Facturer ce client » : une seule facture
 * d'abonnement par client et par mois, au prix mensuel effectif du contrat. Les factures
 * issues d'un devis ne comptent pas.
 */
class FacturerAbonnements
{
    public function __construct(private readonly EmettreFacture $emettre) {}

    /**
     * Contrats à facturer pour le mois : un par client (le plus récent couvrant le mois),
     * clients déjà facturés exclus.
     *
     * @return Collection<int, Contrat>
     */
    public function aFacturer(CarbonImmutable $mois, ?Client $client = null): Collection
    {
        $debut = $mois->startOfMonth();
        $fin = $mois->endOfMonth();

        return Contrat::query()
            ->with(['client:id,raison_sociale,compte_comptable', 'formule'])
            ->whereDate('date_debut', '<=', $fin->toDateString())
            ->whereDate('date_fin', '>=', $debut->toDateString())
            ->when($client, fn ($q) => $q->where('client_id', $client?->id))
            ->whereNotIn('client_id', Facture::query()->select('client_id')->where('mois_actif', $mois->format('Y-m')))
            ->orderByDesc('date_debut')->orderByDesc('id')
            ->get()
            ->unique('client_id')
            ->sortBy(fn (Contrat $c) => mb_strtolower($c->client->raison_sociale))
            ->values()
            ->toBase();
    }

    public function dejaFactures(CarbonImmutable $mois): int
    {
        return Facture::query()->where('mois_actif', $mois->format('Y-m'))->count();
    }

    /**
     * @return array{creees: Collection<int, Facture>, ignorees: int}
     */
    public function handle(CarbonImmutable $mois, ?Client $client = null): array
    {
        $creees = collect();
        $ignorees = 0;

        foreach ($this->aFacturer($mois, $client) as $contrat) {
            try {
                $creees->push($this->facturer($contrat, $mois));
            } catch (UniqueConstraintViolationException) {
                // Facturé entre-temps par un autre utilisateur : l'index unique protège.
                $ignorees++;
            }
        }

        return ['creees' => $creees, 'ignorees' => $ignorees];
    }

    public function facturer(Contrat $contrat, CarbonImmutable $mois): Facture
    {
        $designation = __('factures.line_subscription', [
            'formule' => $contrat->formule->nom,
            'mois' => $mois->format('Y-m'),
            'du' => Fmt::date($contrat->date_debut),
            'au' => Fmt::date($contrat->date_fin),
        ]);

        // Fiche complète : la facture fige toutes les coordonnées (MF/CIN, adresse…).
        $client = Client::query()->findOrFail($contrat->client_id);

        return $this->emettre->handle($client, TypeFacture::Abonnement, [[
            'designation' => $designation,
            'quantite' => 1,
            'unite' => null,
            'prix_unitaire' => $contrat->prixMensuelEffectif(),
        ]], [
            'contrat_id' => $contrat->id,
            'periode_du' => $contrat->date_debut,
            'periode_au' => $contrat->date_fin,
            'mois' => $mois->format('Y-m'),
            'mois_actif' => $mois->format('Y-m'),
        ]);
    }
}
