<?php

namespace App\Services;

use App\Actions\Facturation\EmettreFacture;
use App\Enums\TypeFacture;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Facture;
use App\Models\Service;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consommations de services (impression, photocopies, nettoyage, pause café…) :
 * saisie au fil de l'eau, puis facturation, soit en lignes de la pièce d'abonnement
 * du mois, soit seules (« Facturer maintenant »). TVA 19 % comme le reste de la pièce.
 */
class Consommations
{
    public function __construct(private readonly EmettreFacture $emettre) {}

    /**
     * @param  array{client_id: int, service_id: int, date: string, quantite: int, prix_unitaire?: Money|null, note?: string|null}  $data
     */
    public function enregistrer(array $data, ?Consommation $consommation = null): Consommation
    {
        $service = Service::query()->findOrFail($data['service_id']);
        if ($consommation?->estFacturee()) {
            throw new DomainException(__('services.errors.invoiced'));
        }
        if (! $service->actif && $consommation?->service_id !== $service->id) {
            throw new DomainException(__('services.errors.inactive'));
        }

        $valeurs = [
            'client_id' => $data['client_id'],
            'service_id' => $service->id,
            'date' => $data['date'],
            'quantite' => $data['quantite'],
            'designation' => $service->nom,
            'unite' => $service->unite,
            'prix_unitaire' => $data['prix_unitaire'] ?? $service->prix_unitaire,
            'note' => $data['note'] ?? null,
        ];

        if ($consommation) {
            $consommation->update($valeurs);

            return $consommation;
        }

        return Consommation::query()->create($valeurs + ['saisi_par' => auth()->id()]);
    }

    /**
     * Consommations à facturer du client, verrouillées (à appeler dans une transaction).
     *
     * @return Collection<int, Consommation>
     */
    public function enAttentePourFacture(Client $client, ?CarbonImmutable $jusquAu = null): Collection
    {
        return Consommation::query()->aFacturer()->where('client_id', $client->id)
            ->whereDate('date', '<=', ($jusquAu ?? CarbonImmutable::today())->toDateString())
            ->orderBy('date')->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Lignes de facture : une par service et par prix, quantités additionnées.
     *
     * @param  Collection<int, Consommation>  $consommations
     * @return list<array{designation: string, quantite: int, unite: string|null, prix_unitaire: Money}>
     */
    public function lignes(Collection $consommations): array
    {
        $lignes = [];
        foreach ($consommations->groupBy(fn (Consommation $c) => $c->service_id.'|'.$c->prix_unitaire->millimes.'|'.$c->designation) as $groupe) {
            /** @var Consommation $premiere */
            $premiere = $groupe->first();
            $du = $groupe->min(fn (Consommation $c) => $c->date->toDateString());
            $au = $groupe->max(fn (Consommation $c) => $c->date->toDateString());
            $lignes[] = [
                'designation' => $du === $au
                    ? __('services.line_one', ['service' => $premiere->designation, 'date' => Fmt::date($du)])
                    : __('services.line_period', ['service' => $premiere->designation, 'du' => Fmt::date($du), 'au' => Fmt::date($au)]),
                'quantite' => (int) $groupe->sum('quantite'),
                'unite' => $premiere->unite,
                'prix_unitaire' => $premiere->prix_unitaire,
            ];
        }

        return $lignes;
    }

    /**
     * @param  Collection<int, Consommation>  $consommations
     */
    public function rattacher(Facture $facture, Collection $consommations): void
    {
        if ($consommations->isNotEmpty()) {
            Consommation::query()->whereIn('id', $consommations->pluck('id')->all())->update(['facture_id' => $facture->id]);
        }
    }

    /**
     * « Facturer maintenant » : une pièce avec les seules consommations en attente du client.
     */
    public function facturer(Client $client): Facture
    {
        $client = Client::query()->findOrFail($client->id); // fiche complète, figée sur la pièce

        return DB::transaction(function () use ($client) {
            $consommations = $this->enAttentePourFacture($client);
            if ($consommations->isEmpty()) {
                throw new DomainException(__('services.errors.nothing'));
            }
            $du = $consommations->min(fn (Consommation $c) => $c->date->toDateString());
            $au = $consommations->max(fn (Consommation $c) => $c->date->toDateString());
            $facture = $this->emettre->handle($client, TypeFacture::Services, $this->lignes($consommations), [
                'periode_du' => $du,
                'periode_au' => $au,
            ]);
            $this->rattacher($facture, $consommations);

            return $facture;
        });
    }

    /**
     * Pièce annulée (avoir ou annulation du mémoire) : ses consommations redeviennent à facturer.
     */
    public static function liberer(Facture $facture): void
    {
        Consommation::query()->where('facture_id', $facture->id)->update(['facture_id' => null, 'facture_annulee_id' => $facture->id]);
    }

    /**
     * Consommations à facturer, regroupées par client (montant HT).
     *
     * @return list<array{client_id: int, nombre: int, total: Money, premiere: string, derniere: string}>
     */
    public function attenteParClient(): array
    {
        $lignes = [];
        foreach (DB::table('consommations')->whereNull('facture_id')
            ->selectRaw('client_id, count(*) as nombre, sum(quantite * prix_unitaire) as total, min(date) as premiere, max(date) as derniere')
            ->groupBy('client_id')->get() as $r) {
            $lignes[] = [
                'client_id' => (int) $r->client_id,
                'nombre' => (int) $r->nombre,
                'total' => Money::ofMillimes((int) $r->total),
                'premiere' => (string) $r->premiere,
                'derniere' => (string) $r->derniere,
            ];
        }

        return $lignes;
    }
}
