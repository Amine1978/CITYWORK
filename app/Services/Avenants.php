<?php

namespace App\Services;

use App\Enums\StatutContrat;
use App\Exceptions\BureauIndisponible;
use App\Models\Avenant;
use App\Models\Bureau;
use App\Models\Contrat;
use App\Models\FactureMois;
use App\Models\Formule;
use App\Models\SignatureContrat;
use App\Models\User;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Avenants aux contrats.
 *
 * Un avenant qui touche la facturation ou la réservation (prix, formule, bureau, services)
 * et prend effet après le début du contrat clôt la période en cours la veille de la date
 * d'effet (statut « Modifié par avenant ») et ouvre une nouvelle période liée, aux nouvelles
 * conditions, jusqu'à la fin du contrat : la facturation au prorata, le dépôt de garantie et
 * l'historique suivent comme pour un renouvellement. Sinon (date de fin ou clause seules,
 * ou effet dès le début), le contrat est modifié sur place. Les factures émises ne changent pas.
 *
 * @phpstan-import-type ServiceLigne from Avenant
 *
 * @phpstan-type Donnees array{date_effet: string, change_prix?: bool, prix_mensuel?: Money|null, formule_id?: int|null, change_bureau?: bool, bureau_id?: int|null, date_fin?: string|null, services?: list<ServiceLigne>|null, clause?: string|null}
 */
class Avenants
{
    public function __construct(private readonly Reservations $reservations) {}

    /**
     * @param  Donnees  $donnees
     */
    public function creer(Contrat $contrat, array $donnees, ?User $auteur = null): Avenant
    {
        return DB::transaction(function () use ($contrat, $donnees, $auteur) {
            $verrou = Contrat::query()->with(['formule', 'bureau', 'services'])->whereKey($contrat->id)->lockForUpdate()->firstOrFail();
            $this->assertModifiable($verrou);
            if ($verrou->avenants()->whereIn('statut', Avenant::EN_COURS)->exists()) {
                throw new DomainException(__('avenants.errors.en_cours'));
            }
            $origine = $verrou->origine();
            $numero = (int) Avenant::query()->where('contrat_origine_id', $origine->id)->lockForUpdate()->max('numero') + 1;

            $avenant = new Avenant([
                'contrat_id' => $verrou->id,
                'contrat_origine_id' => $origine->id,
                'numero' => $numero,
                'avant' => self::conditions($verrou),
                'cree_par' => $auteur?->id,
            ]);
            $this->remplir($avenant, $verrou, $donnees);
            $avenant->save();

            activity('contrats')->performedOn($verrou)->causedBy($auteur)
                ->withProperties(['avenant' => $avenant->id, 'numero' => $numero])->log('Avenant créé');

            return $avenant;
        });
    }

    /**
     * @param  Donnees  $donnees
     */
    public function modifier(Avenant $avenant, array $donnees): Avenant
    {
        if (! $avenant->estModifiable()) {
            throw new DomainException(__('avenants.errors.non_modifiable'));
        }
        $contrat = $avenant->contrat()->with(['formule', 'bureau', 'services'])->firstOrFail();
        $this->assertModifiable($contrat);
        $avenant->avant = self::conditions($contrat);
        $this->remplir($avenant, $contrat, $donnees);
        $avenant->save();

        return $avenant;
    }

    /**
     * Avertissements avant application : mois déjà facturés, bureau occupé.
     *
     * @return list<string>
     */
    public function avertissements(Avenant $avenant): array
    {
        $avenant->loadMissing(['contrat', 'bureau']);
        $contrat = $avenant->contrat;
        $messages = [];

        if ($avenant->changeConditions() || $avenant->changeDateFin()) {
            $depuis = $avenant->date_effet->startOfMonth();
            $mois = FactureMois::query()->where('client_id', $contrat->client_id)
                ->where('mois_actif', '>=', $depuis->format('Y-m'))->orderBy('mois_actif')->pluck('mois_actif')->all();
            if ($mois !== []) {
                $messages[] = __('avenants.warnings.factures', ['mois' => implode(', ', $mois)]);
            }
        }

        $bureau = $this->bureauCible($avenant, $contrat);
        if ($bureau !== null) {
            ['du' => $du, 'au' => $au] = $this->periodeBureau($avenant, $contrat);
            $conflit = $this->reservations->conflit($bureau->id, $du, $au, $contrat->occupation?->id);
            if ($conflit !== null && $conflit->client_id !== $contrat->client_id) {
                $messages[] = __('avenants.warnings.bureau', [
                    'bureau' => $bureau->intitule, 'client' => $conflit->client->raison_sociale ?? '—',
                    'du' => Fmt::date($conflit->du), 'au' => Fmt::date($conflit->au),
                ]);
            }
        }

        return $messages;
    }

    /**
     * Applique l'avenant (signé électroniquement ou validé par le centre).
     *
     * @throws DomainException
     */
    public function appliquer(Avenant $avenant, ?User $par = null, bool $manuel = false): Avenant
    {
        return DB::transaction(function () use ($avenant, $par, $manuel) {
            /** @var Avenant $a */
            $a = Avenant::query()->withoutGlobalScopes()->whereKey($avenant->id)->lockForUpdate()->firstOrFail();
            if (! $a->estEnCours()) {
                throw new DomainException(__('avenants.errors.deja_traite'));
            }
            $contrat = Contrat::query()->withoutGlobalScopes()->with(['formule', 'bureau', 'client', 'occupation', 'services'])
                ->whereKey($a->contrat_id)->lockForUpdate()->firstOrFail();
            $this->assertModifiable($contrat);
            $this->assertDates($a, $contrat);

            $scinder = $a->changeConditions() && $a->date_effet->greaterThan($contrat->date_debut);
            $resultat = $scinder ? $this->scinder($a, $contrat) : $this->surPlace($a, $contrat);

            $a->fill([
                'statut' => Avenant::APPLIQUE,
                'applique_le' => CarbonImmutable::now(),
                'applique_par' => $par?->id,
                'valide_manuellement' => $manuel,
                'contrat_resultant_id' => $resultat->id,
                'erreur' => null,
            ])->save();

            activity('contrats')->performedOn($resultat)->causedBy($par)
                ->withProperties(['avenant' => $a->id, 'numero' => $a->numero, 'scission' => $scinder, 'manuel' => $manuel])
                ->log($manuel ? 'Avenant validé et appliqué' : 'Avenant signé et appliqué');

            return $a;
        });
    }

    /**
     * Après la signature électronique : applique l'avenant ; en cas d'empêchement (bureau
     * devenu occupé…), l'avenant reste « signé » avec l'erreur, à appliquer après correction.
     */
    public function apresSignature(Avenant $avenant): void
    {
        try {
            $this->appliquer($avenant);
        } catch (DomainException $e) {
            Avenant::query()->withoutGlobalScopes()->whereKey($avenant->id)
                ->update(['statut' => Avenant::SIGNE, 'erreur' => mb_substr($e->getMessage(), 0, 500)]);
        }
    }

    public function annuler(Avenant $avenant, ?User $par = null): void
    {
        if (! $avenant->estEnCours()) {
            throw new DomainException(__('avenants.errors.deja_traite'));
        }
        DB::transaction(function () use ($avenant, $par) {
            $avenant->signatures()->where('statut', SignatureContrat::ENVOYEE)->update(['statut' => SignatureContrat::ANNULEE]);
            $avenant->update(['statut' => Avenant::ANNULE]);
            activity('contrats')->performedOn($avenant->contrat)->causedBy($par)
                ->withProperties(['avenant' => $avenant->id])->log('Avenant annulé');
        });
    }

    /** Supprime un brouillon jamais envoyé (le numéro est libéré s'il était le dernier). */
    public function supprimer(Avenant $avenant): void
    {
        if ($avenant->statut !== Avenant::BROUILLON || $avenant->signatures()->exists()) {
            throw new DomainException(__('avenants.errors.non_modifiable'));
        }
        $avenant->delete();
    }

    /**
     * Instantané des conditions d'un contrat.
     *
     * @return array{formule_id: int, formule: string, prix: int, prix_negocie: bool, bureau_id: int|null, bureau: string|null, date_fin: string, services: list<ServiceLigne>}
     */
    public static function conditions(Contrat $contrat): array
    {
        $contrat->loadMissing(['formule', 'bureau', 'services']);

        return [
            'formule_id' => $contrat->formule_id,
            'formule' => $contrat->formule->nom,
            'prix' => $contrat->prixMensuelEffectif()->millimes,
            'prix_negocie' => $contrat->prix_mensuel !== null,
            'bureau_id' => $contrat->bureau_id,
            'bureau' => $contrat->bureau?->intitule,
            'date_fin' => $contrat->date_fin->toDateString(),
            'services' => $contrat->services->map(fn ($s) => $s->enTableau())->values()->all(),
        ];
    }

    /**
     * Nouvelle période : l'ancienne s'arrête la veille de la date d'effet.
     */
    private function scinder(Avenant $a, Contrat $contrat): Contrat
    {
        $effet = $a->date_effet;
        $veille = $effet->subDay();
        $fin = $a->changeDateFin() ? $a->date_fin : $contrat->date_fin;
        \assert($fin instanceof CarbonImmutable);

        // Réservation actuelle : raccourcie à la veille (réduire ne crée jamais de conflit).
        $occupation = $contrat->occupation;
        if ($occupation !== null && $occupation->au->greaterThanOrEqualTo($effet)) {
            $occupation->update(['au' => $veille->toDateString()]);
        }
        $contrat->update(['date_fin' => $veille->toDateString(), 'statut' => StatutContrat::Modifie]);

        $nouveau = Contrat::query()->create([
            'client_id' => $contrat->client_id,
            'formule_id' => $a->changeFormule() ? $a->formule_id : $contrat->formule_id,
            'bureau_id' => null,
            'date_debut' => $effet->toDateString(),
            'date_fin' => $fin->toDateString(),
            'prix_mensuel' => $this->nouveauPrix($a, $contrat),
            'precedent_id' => $contrat->id,
            'issu_avenant_id' => $a->id,
        ]);
        $this->copierServices($a, $contrat, $nouveau);

        $bureau = $this->bureauCible($a, $contrat);
        if ($bureau !== null) {
            try {
                $this->reservations->reserver($bureau, $contrat->client, $effet, $fin, $nouveau);
            } catch (BureauIndisponible $e) {
                throw new DomainException(__('avenants.errors.bureau', ['message' => $e->getMessage()]));
            }
            $nouveau->update(['bureau_id' => $bureau->id]);
        }

        return $nouveau->refresh();
    }

    /**
     * Modification du contrat lui-même : date de fin, clause seule, ou effet dès le début.
     */
    private function surPlace(Avenant $a, Contrat $contrat): Contrat
    {
        $fin = $a->changeDateFin() ? $a->date_fin : $contrat->date_fin;
        \assert($fin instanceof CarbonImmutable);
        $bureau = $this->bureauCible($a, $contrat);
        $occupation = $contrat->occupation;

        try {
            if ($occupation !== null && $bureau !== null) {
                $this->reservations->deplacer($occupation, $bureau, $contrat->date_debut, $fin);
            } elseif ($occupation !== null) {
                $occupation->delete();
            } elseif ($bureau !== null) {
                $this->reservations->reserver($bureau, $contrat->client, $contrat->date_debut, $fin, $contrat);
            }
        } catch (BureauIndisponible $e) {
            throw new DomainException(__('avenants.errors.bureau', ['message' => $e->getMessage()]));
        }

        $contrat->update([
            'formule_id' => $a->changeFormule() ? $a->formule_id : $contrat->formule_id,
            'prix_mensuel' => $this->nouveauPrix($a, $contrat),
            'bureau_id' => $bureau?->id,
            'date_fin' => $fin->toDateString(),
        ]);
        if ($a->changeServices()) {
            $contrat->services()->delete();
            foreach ($a->services ?? [] as $s) {
                $contrat->services()->create($s);
            }
        }

        return $contrat->refresh();
    }

    private function nouveauPrix(Avenant $a, Contrat $contrat): ?Money
    {
        return match (true) {
            $a->change_prix => $a->prix_mensuel,
            // Changer de formule supprime le prix négocié.
            $a->changeFormule() => null,
            default => $contrat->prix_mensuel,
        };
    }

    private function copierServices(Avenant $a, Contrat $ancien, Contrat $nouveau): void
    {
        $lignes = $a->changeServices() ? ($a->services ?? []) : $ancien->services->map(fn ($s) => $s->enTableau())->all();
        foreach ($lignes as $s) {
            $nouveau->services()->create($s);
        }
    }

    private function bureauCible(Avenant $a, Contrat $contrat): ?Bureau
    {
        if ($a->change_bureau) {
            return $a->bureau_id ? Bureau::query()->find($a->bureau_id) : null;
        }

        return $contrat->bureau_id ? Bureau::query()->find($contrat->bureau_id) : null;
    }

    /**
     * @return array{du: CarbonImmutable, au: CarbonImmutable}
     */
    private function periodeBureau(Avenant $a, Contrat $contrat): array
    {
        $fin = $a->changeDateFin() && $a->date_fin !== null ? $a->date_fin : $contrat->date_fin;
        $du = $a->changeConditions() && $a->date_effet->greaterThan($contrat->date_debut) ? $a->date_effet : $contrat->date_debut;

        return ['du' => $du, 'au' => $fin];
    }

    private function assertModifiable(Contrat $contrat): void
    {
        if ($contrat->statut !== StatutContrat::Actif) {
            throw new DomainException(__('avenants.errors.contrat_inactif'));
        }
        if ($contrat->resiliationDemandee()) {
            throw new DomainException(__('avenants.errors.resiliation'));
        }
    }

    private function assertDates(Avenant $a, Contrat $contrat): void
    {
        if ($a->date_effet->lessThan($contrat->date_debut) || $a->date_effet->greaterThan($contrat->date_fin)) {
            throw new DomainException(__('avenants.errors.date_effet', ['du' => Fmt::date($contrat->date_debut), 'au' => Fmt::date($contrat->date_fin)]));
        }
        if ($a->changeDateFin() && $a->date_fin !== null) {
            $min = $a->changeConditions() ? $a->date_effet : $contrat->date_debut;
            if ($a->date_fin->lessThan($min)) {
                throw new DomainException(__('avenants.errors.date_fin', ['date' => Fmt::date($min)]));
            }
        }
    }

    /**
     * @param  Donnees  $donnees
     */
    private function remplir(Avenant $avenant, Contrat $contrat, array $donnees): void
    {
        $avenant->date_effet = CarbonImmutable::parse($donnees['date_effet'])->startOfDay();
        $avenant->change_prix = (bool) ($donnees['change_prix'] ?? false);
        $avenant->prix_mensuel = $avenant->change_prix ? ($donnees['prix_mensuel'] ?? null) : null;
        $formuleId = $donnees['formule_id'] ?? null;
        $avenant->formule_id = $formuleId !== null && $formuleId !== $contrat->formule_id ? (int) $formuleId : null;
        $avenant->change_bureau = (bool) ($donnees['change_bureau'] ?? false);
        $avenant->bureau_id = $avenant->change_bureau ? ($donnees['bureau_id'] ?? null) : null;
        if ($avenant->change_bureau && $avenant->bureau_id === $contrat->bureau_id) {
            $avenant->change_bureau = false;
            $avenant->bureau_id = null;
        }
        $fin = $donnees['date_fin'] ?? null;
        $avenant->date_fin = $fin !== null && $fin !== '' && $fin !== $contrat->date_fin->toDateString() ? CarbonImmutable::parse($fin)->startOfDay() : null;
        $avenant->services = $donnees['services'] ?? null;
        $avenant->clause = filled($donnees['clause'] ?? null) ? trim((string) $donnees['clause']) : null;

        // Formule qui réserve un bureau : le changement ne doit pas laisser le client sans bureau.
        if ($avenant->formule_id !== null) {
            $formule = Formule::query()->findOrFail($avenant->formule_id);
            $bureauFinal = $avenant->change_bureau ? $avenant->bureau_id : $contrat->bureau_id;
            if (! $formule->reserve_bureau && $bureauFinal !== null && ! $avenant->change_bureau) {
                // Une formule sans bureau libère le bureau actuel.
                $avenant->change_bureau = true;
                $avenant->bureau_id = null;
            }
        }

        if ($avenant->resume() === []) {
            throw new DomainException(__('avenants.errors.aucun_changement'));
        }
        $this->assertDates($avenant, $contrat);
    }
}
