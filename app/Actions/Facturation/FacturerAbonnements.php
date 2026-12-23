<?php

namespace App\Actions\Facturation;

use App\Enums\TypeFacture;
use App\Exceptions\MoisDejaFactures;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * « Facturer tous les abonnements du mois », « Facturer ce client » et facturation à l'avance
 * (plusieurs mois, une ligne par mois) : une seule pièce d'abonnement par client et par mois, au prix mensuel effectif du contrat. Les factures
 * issues d'un devis ne comptent pas.
 */
class FacturerAbonnements
{
    public function __construct(private readonly EmettreFacture $emettre) {}

    /**
     * Contrats à facturer pour le mois : un par client (le plus récent couvrant le mois),
     * clients dont le mois est déjà couvert (y compris par une facturation à l'avance) exclus.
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
            ->whereNotIn('client_id', FactureMois::query()->select('client_id')->where('mois_actif', $mois->format('Y-m')))
            ->orderByDesc('date_debut')->orderByDesc('id')
            ->get()
            ->unique('client_id')
            ->sortBy(fn (Contrat $c) => mb_strtolower($c->client->raison_sociale))
            ->values()
            ->toBase();
    }

    public function dejaFactures(CarbonImmutable $mois): int
    {
        return FactureMois::query()->where('mois_actif', $mois->format('Y-m'))->count();
    }

    /**
     * Pièce en cours couvrant ce mois pour le client.
     */
    public function pieceDuMois(Client $client, CarbonImmutable $mois): ?Facture
    {
        return FactureMois::query()->with('facture')->where('client_id', $client->id)
            ->where('mois_actif', $mois->format('Y-m'))->first()?->facture;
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
            } catch (UniqueConstraintViolationException|MoisDejaFactures) {
                // Facturé entre-temps par un autre utilisateur : l'index unique protège.
                $ignorees++;
            }
        }

        return ['creees' => $creees, 'ignorees' => $ignorees];
    }

    public function facturer(Contrat $contrat, CarbonImmutable $mois): Facture
    {
        return $this->facturerPeriode($contrat, $mois, $mois);
    }

    /**
     * Mois (AAAA-MM) que couvre le contrat, du mois de début au mois de fin.
     *
     * @return list<string>
     */
    public function moisDuContrat(Contrat $contrat): array
    {
        return self::moisEntre(CarbonImmutable::parse($contrat->date_debut), CarbonImmutable::parse($contrat->date_fin));
    }

    /**
     * Mois du contrat pas encore couverts par une pièce du client.
     *
     * @return list<string>
     */
    public function moisFacturables(Contrat $contrat): array
    {
        $mois = $this->moisDuContrat($contrat);
        $pris = FactureMois::query()->where('client_id', $contrat->client_id)->whereIn('mois_actif', $mois)->pluck('mois_actif')->all();

        return array_values(array_diff($mois, $pris));
    }

    /**
     * @return list<string>
     */
    public static function moisEntre(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $mois = [];
        for ($m = $du->startOfMonth(); $m->lte($au->startOfMonth()); $m = $m->addMonthNoOverflow()) {
            $mois[] = $m->format('Y-m');
        }

        return $mois;
    }

    /**
     * Une pièce pour un ou plusieurs mois du contrat (facturation à l'avance possible),
     * une ligne par mois au prix mensuel effectif.
     */
    public function facturerPeriode(Contrat $contrat, CarbonImmutable $du, CarbonImmutable $au): Facture
    {
        $mois = self::moisEntre($du, $au);
        if ($mois === []) {
            throw new DomainException(__('factures.avance.errors.order'));
        }
        if (array_diff($mois, $this->moisDuContrat($contrat)) !== []) {
            throw new DomainException(__('factures.avance.errors.outside', [
                'du' => Fmt::date($contrat->date_debut), 'au' => Fmt::date($contrat->date_fin),
            ]));
        }

        $contrat->loadMissing('formule');
        // Fiche complète : la pièce fige toutes les coordonnées (MF/CIN, adresse…).
        $client = Client::query()->findOrFail($contrat->client_id);

        return DB::transaction(function () use ($contrat, $client, $mois) {
            $pris = FactureMois::query()->where('client_id', $client->id)->whereIn('mois_actif', $mois)
                ->orderBy('mois')->lockForUpdate()->pluck('mois_actif')->all();
            if ($pris !== []) {
                throw new MoisDejaFactures($pris);
            }

            $lignes = array_map(fn (string $m) => [
                'designation' => __('factures.line_subscription', [
                    'formule' => $contrat->formule->nom,
                    'mois' => $m,
                    'du' => Fmt::date($contrat->date_debut),
                    'au' => Fmt::date($contrat->date_fin),
                ]),
                'quantite' => 1,
                'unite' => null,
                'prix_unitaire' => $contrat->prixMensuelEffectif(),
            ], $mois);

            $premier = $mois[0];
            $dernier = $mois[count($mois) - 1];
            $facture = $this->emettre->handle($client, TypeFacture::Abonnement, $lignes, [
                'contrat_id' => $contrat->id,
                'periode_du' => $contrat->date_debut,
                'periode_au' => $contrat->date_fin,
                'mois' => $premier,
                'mois_fin' => $dernier !== $premier ? $dernier : null,
                'mois_actif' => $premier,
            ]);

            foreach ($mois as $m) {
                FactureMois::query()->create(['facture_id' => $facture->id, 'client_id' => $client->id, 'mois' => $m, 'mois_actif' => $m]);
            }

            return $facture;
        });
    }
}
