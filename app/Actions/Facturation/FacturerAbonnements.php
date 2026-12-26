<?php

namespace App\Actions\Facturation;

use App\Enums\StatutContrat;
use App\Enums\TypeFacture;
use App\Exceptions\MoisDejaFactures;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Services\Consommations;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * « Facturer tous les abonnements du mois », « Facturer ce client » et facturation à l'avance
 * (plusieurs mois, une ligne par mois et par contrat) : une seule pièce d'abonnement par client et par mois,
 * au prix mensuel effectif du contrat, au prorata des jours loués si le mois est incomplet. Les factures
 * issues d'un devis ne comptent pas.
 */
class FacturerAbonnements
{
    public function __construct(
        private readonly EmettreFacture $emettre,
        private readonly Consommations $consommations,
    ) {}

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
            ->where('statut', '!=', StatutContrat::Annule->value)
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
     * Période de location d'un mois facturé : du 1er au dernier jour du mois, bornée par le
     * contrat (premier et dernier mois incomplets).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function periodeDuMois(Contrat $contrat, string $mois): array
    {
        $debut = CarbonImmutable::createFromFormat('!Y-m', $mois) ?: CarbonImmutable::parse($mois.'-01');

        return [$debut->max($contrat->date_debut), $debut->endOfMonth()->startOfDay()->min($contrat->date_fin)];
    }

    /**
     * Désignation d'une ligne d'abonnement : « Formule – AAAA-MM – Période : du … au … »,
     * avec la période de location du mois (facture, mémoire et avis d'échéance), et la
     * mention du prorata si le mois est incomplet.
     */
    public static function designation(Contrat $contrat, string $mois, ?CarbonImmutable $du = null, ?CarbonImmutable $au = null): string
    {
        [$debut, $fin] = self::periodeDuMois($contrat, $mois);
        $du ??= $debut;
        $au ??= $fin;
        $texte = __('factures.line_subscription', [
            'formule' => $contrat->formule->nom, 'mois' => $mois, 'du' => Fmt::date($du), 'au' => Fmt::date($au),
        ]);
        [$jours, $total] = self::joursLoues($mois, $du, $au);

        return $jours < $total ? $texte.' '.__('factures.line_prorata', ['jours' => $jours, 'total' => $total]) : $texte;
    }

    /**
     * Jours loués dans le mois et nombre de jours du mois.
     *
     * @return array{0: int, 1: int}
     */
    public static function joursLoues(string $mois, CarbonImmutable $du, CarbonImmutable $au): array
    {
        $debut = CarbonImmutable::createFromFormat('!Y-m', $mois) ?: CarbonImmutable::parse($mois.'-01');

        return [(int) $du->startOfDay()->diffInDays($au->startOfDay()) + 1, $debut->daysInMonth];
    }

    /**
     * Prix du mois au prorata des jours loués (jours réels du mois), arrondi au millime.
     */
    public static function prixDuMois(Contrat $contrat, string $mois, CarbonImmutable $du, CarbonImmutable $au): Money
    {
        [$jours, $total] = self::joursLoues($mois, $du, $au);
        $prix = $contrat->prixMensuelEffectif();

        return $jours >= $total ? $prix : $prix->multiplyFraction($jours, $total);
    }

    /**
     * Lignes d'abonnement d'un mois pour le client du contrat : une ligne par contrat couvrant
     * le mois (renouvellement en cours de mois : ancien et nouveau contrat), chacune au prorata
     * de sa période de location. Les contrats annulés sont exclus ; un chevauchement éventuel
     * n'est jamais facturé deux fois.
     *
     * Les services mensuels du contrat (avenants) suivent chaque ligne, au même prorata.
     *
     * @return list<array{designation: string, quantite: int, unite: string|null, prix_unitaire: Money, formule_id: int|null, du: CarbonImmutable, au: CarbonImmutable}>
     */
    public static function lignesDuMois(Contrat $contrat, string $mois): array
    {
        $debutMois = CarbonImmutable::createFromFormat('!Y-m', $mois) ?: CarbonImmutable::parse($mois.'-01');
        $finMois = $debutMois->endOfMonth()->startOfDay();
        $contrats = Contrat::query()->with(['formule', 'services'])
            ->where('client_id', $contrat->client_id)
            ->where('statut', '!=', StatutContrat::Annule->value)
            ->whereDate('date_debut', '<=', $finMois->toDateString())
            ->whereDate('date_fin', '>=', $debutMois->toDateString())
            ->orderBy('date_debut')->orderBy('id')
            ->get();
        // L'instance reçue remplace celle de la base (dates simulées d'une résiliation).
        $contrats = $contrats->reject(fn (Contrat $c) => $c->id === $contrat->id)
            ->push($contrat->loadMissing(['formule', 'services']))
            ->sortBy(fn (Contrat $c) => $c->date_debut->toDateString().'-'.str_pad((string) $c->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $lignes = [];
        $curseur = null;
        foreach ($contrats as $c) {
            [$du, $au] = self::periodeDuMois($c, $mois);
            if ($curseur !== null && $du->lte($curseur)) {
                $du = $curseur->addDay();
            }
            if ($du->gt($au)) {
                continue;
            }
            $curseur = $au;
            $lignes[] = [
                'designation' => self::designation($c, $mois, $du, $au),
                'quantite' => 1,
                'unite' => null,
                'prix_unitaire' => self::prixDuMois($c, $mois, $du, $au),
                'formule_id' => $c->formule_id,
                'du' => $du,
                'au' => $au,
            ];
            [$jours, $total] = self::joursLoues($mois, $du, $au);
            foreach ($c->services as $s) {
                $texte = __('factures.line_service', ['service' => $s->designation, 'mois' => $mois, 'du' => Fmt::date($du), 'au' => Fmt::date($au)]);
                $lignes[] = [
                    'designation' => $jours < $total ? $texte.' '.__('factures.line_prorata', ['jours' => $jours, 'total' => $total]) : $texte,
                    'quantite' => $s->quantite,
                    'unite' => $s->unite,
                    'prix_unitaire' => $jours >= $total ? $s->prix_unitaire : $s->prix_unitaire->multiplyFraction($jours, $total),
                    'formule_id' => null,
                    'du' => $du,
                    'au' => $au,
                ];
            }
        }

        return $lignes;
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

            $abonnement = [];
            foreach ($mois as $m) {
                array_push($abonnement, ...self::lignesDuMois($contrat, $m));
            }
            $lignes = array_map(fn (array $l) => array_diff_key($l, ['du' => 1, 'au' => 1]), $abonnement);

            // Consommations de services en attente : ajoutées à la pièce d'abonnement.
            $consommations = $this->consommations->enAttentePourFacture($client);
            $lignes = [...$lignes, ...$this->consommations->lignes($consommations)];

            $premier = $mois[0];
            $dernier = $mois[count($mois) - 1];
            $facture = $this->emettre->handle($client, TypeFacture::Abonnement, $lignes, [
                'contrat_id' => $contrat->id,
                // Période de location couverte par la pièce (et non la durée du contrat).
                'periode_du' => $abonnement[0]['du'],
                'periode_au' => $abonnement[count($abonnement) - 1]['au'],
                'mois' => $premier,
                'mois_fin' => $dernier !== $premier ? $dernier : null,
                'mois_actif' => $premier,
            ]);

            foreach ($mois as $m) {
                FactureMois::query()->create(['facture_id' => $facture->id, 'client_id' => $client->id, 'mois' => $m, 'mois_actif' => $m]);
            }
            $this->consommations->rattacher($facture, $consommations);

            return $facture;
        });
    }
}
