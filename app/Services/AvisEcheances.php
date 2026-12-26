<?php

namespace App\Services;

use App\Actions\Facturation\EmettreFacture;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\EnvoiAvis;
use App\Enums\StatutAvis;
use App\Enums\TypeDocument;
use App\Jobs\EnvoyerAvisEcheance;
use App\Models\AvisEcheance;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Support\Fmt;
use App\Support\Totaux;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avis d'échéance : appel, avant la période, du montant d'un mois d'abonnement (prix mensuel
 * effectif du contrat, TVA et timbre, comme la facture qui suivra). Un avis par client et par
 * mois, seulement pour les mois pas encore facturés. Envoi par e-mail avec le PDF.
 */
class AvisEcheances
{
    public function __construct(
        private readonly FacturerAbonnements $abonnements,
        private readonly Numerotation $numerotation,
    ) {}

    /**
     * Contrats dont l'avis du mois reste à émettre : mois non facturé, pas d'avis en cours.
     *
     * @return Collection<int, Contrat>
     */
    public function aEmettre(CarbonImmutable $mois, ?Client $client = null): Collection
    {
        $avec = AvisEcheance::query()->enCours()->where('mois', $mois->format('Y-m'))->pluck('client_id')->all();

        return $this->abonnements->aFacturer($mois, $client)
            ->reject(fn (Contrat $c) => in_array($c->client_id, $avec, true))
            ->values();
    }

    public function emettre(Contrat $contrat, CarbonImmutable $mois): AvisEcheance
    {
        $m = $mois->format('Y-m');
        $debut = $mois->startOfMonth();
        $fin = $mois->endOfMonth();
        $du = CarbonImmutable::parse($contrat->date_debut);
        $au = CarbonImmutable::parse($contrat->date_fin);
        if ($du->gt($fin) || $au->lt($debut)) {
            throw new DomainException(__('avis.errors.outside', ['mois' => Fmt::mois($m)]));
        }
        $contrat->loadMissing('formule');
        $client = Client::query()->findOrFail($contrat->client_id);

        return DB::transaction(function () use ($contrat, $client, $m, $debut) {
            if (FactureMois::query()->where('client_id', $client->id)->where('mois_actif', $m)->lockForUpdate()->exists()) {
                throw new DomainException(__('avis.errors.billed', ['client' => $client->raison_sociale, 'mois' => Fmt::mois($m)]));
            }
            if (AvisEcheance::query()->where('cle_active', AvisEcheance::cle($client->id, $m))->lockForUpdate()->exists()) {
                throw new DomainException(__('avis.errors.exists', ['client' => $client->raison_sociale, 'mois' => Fmt::mois($m)]));
            }

            $date = CarbonImmutable::today();
            // Mêmes lignes que la future pièce : prorata, renouvellement en cours de mois.
            $lignes = FacturerAbonnements::lignesDuMois($contrat, $m);
            $totaux = Totaux::calculer(array_map(fn (array $l) => $l['prix_unitaire']->times($l['quantite']), $lignes));

            return AvisEcheance::query()->create([
                'numero' => $this->numerotation->suivant(TypeDocument::AvisEcheance, $date),
                'client_id' => $client->id,
                'contrat_id' => $contrat->id,
                'mois' => $m,
                'cle_active' => AvisEcheance::cle($client->id, $m),
                'date' => $date,
                'echeance' => self::echeance($date, $debut),
                'periode_du' => $lignes[0]['du'],
                'periode_au' => $lignes[count($lignes) - 1]['au'],
                'designation' => implode("\n", array_column($lignes, 'designation')),
                'lignes' => array_map(fn (array $l) => ['designation' => $l['designation'].($l['quantite'] > 1 ? ' × '.$l['quantite'] : ''), 'montant' => $l['prix_unitaire']->times($l['quantite'])->millimes], $lignes),
                'client_snapshot' => EmettreFacture::coordonneesClient($client),
                'centre_snapshot' => EmettreFacture::coordonneesCentre(),
                'cree_par' => auth()->id(),
            ] + $totaux->colonnes());
        });
    }

    /**
     * Payable au premier jour du mois ; si le mois a déjà commencé, au délai habituel.
     */
    public static function echeance(CarbonImmutable $date, CarbonImmutable $debutMois): CarbonImmutable
    {
        return $date->lt($debutMois) ? $debutMois : $date->addDays((int) config('citywork.echeance_jours'));
    }

    /**
     * « Émettre les avis du mois » : un avis par client concerné, envoi éventuel par e-mail.
     *
     * @return array{creees: Collection<int, AvisEcheance>, ignorees: int}
     */
    public function emettreMois(CarbonImmutable $mois, bool $envoyer, ?Client $client = null): array
    {
        $creees = collect();
        $ignorees = 0;
        foreach ($this->aEmettre($mois, $client) as $contrat) {
            try {
                $creees->push($this->emettre($contrat, $mois));
            } catch (UniqueConstraintViolationException|DomainException) {
                $ignorees++; // émis ou facturé entre-temps
            }
        }
        if ($envoyer) {
            $creees->each(fn (AvisEcheance $a) => $this->envoyer($a));
        }

        return ['creees' => $creees, 'ignorees' => $ignorees];
    }

    /**
     * Envoi par e-mail (file d'attente) à l'adresse actuelle du client ; sans adresse, l'avis
     * est marqué « Sans e-mail » (à remettre en main propre ou par le portail).
     */
    public function envoyer(AvisEcheance $avis): AvisEcheance
    {
        if ($avis->estAnnule()) {
            throw new DomainException(__('avis.errors.cancelled', ['numero' => $avis->numero]));
        }
        $email = $avis->client()->value('email') ?: ($avis->client_snapshot['email'] ?? null);
        if (blank($email)) {
            $avis->update(['envoi' => EnvoiAvis::SansEmail, 'destinataire' => null, 'envoi_erreur' => null]);

            return $avis;
        }
        $avis->update(['envoi' => EnvoiAvis::EnCours, 'destinataire' => $email, 'envoi_erreur' => null]);
        EnvoyerAvisEcheance::dispatch($avis)->afterCommit();

        return $avis;
    }

    public function annuler(AvisEcheance $avis, string $motif): AvisEcheance
    {
        if ($avis->estAnnule()) {
            throw new DomainException(__('avis.errors.cancelled', ['numero' => $avis->numero]));
        }
        $avis->update(['statut' => StatutAvis::Annule, 'cle_active' => null, 'motif_annulation' => $motif]);

        return $avis;
    }

    /**
     * Envoi automatique quotidien : à partir de N jours avant le mois suivant, émet les avis
     * manquants de ce mois et envoie ceux qui ne sont pas encore partis.
     *
     * @return array{mois: string|null, emis: int, envoyes: int}
     */
    public function automatique(?CarbonImmutable $aujourdhui = null): array
    {
        $centre = Centre::current();
        $aujourdhui ??= CarbonImmutable::today();
        $mois = $aujourdhui->startOfMonth()->addMonthNoOverflow();
        if (! $centre->avisAutomatique() || $aujourdhui->lt($mois->subDays($centre->avisJoursAvant()))) {
            return ['mois' => null, 'emis' => 0, 'envoyes' => 0];
        }

        $emis = $this->emettreMois($mois, false)['creees']->count();
        $envoyes = 0;
        AvisEcheance::query()->enCours()->where('mois', $mois->format('Y-m'))->whereNull('envoi')
            ->orderBy('id')->each(function (AvisEcheance $a) use (&$envoyes) {
                $this->envoyer($a);
                $envoyes++;
            });

        return ['mois' => $mois->format('Y-m'), 'emis' => $emis, 'envoyes' => $envoyes];
    }

    /**
     * Pièce (facture ou mémoire) émise ensuite pour le mois de chaque avis, en une requête.
     *
     * @param  iterable<AvisEcheance>  $avis
     * @return array<int, Facture> par id d'avis
     */
    public function pieces(iterable $avis): array
    {
        $liste = collect($avis);
        if ($liste->isEmpty()) {
            return [];
        }
        $lignes = FactureMois::query()->with('facture:id,numero,nature,statut')
            ->whereIn('client_id', $liste->pluck('client_id')->unique())
            ->whereIn('mois_actif', $liste->pluck('mois')->unique())
            ->get()->keyBy(fn (FactureMois $fm) => $fm->client_id.':'.$fm->mois_actif);

        $pieces = [];
        foreach ($liste as $a) {
            $f = $lignes->get($a->client_id.':'.$a->mois)?->facture;
            if ($f) {
                $pieces[$a->id] = $f;
            }
        }

        return $pieces;
    }
}
