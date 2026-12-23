<?php

namespace App\Services;

use App\Enums\NiveauRelance;
use App\Enums\StatutRelance;
use App\Jobs\EnvoyerRelance;
use App\Models\Centre;
use App\Models\Facture;
use App\Models\Relance;
use App\Models\User;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Relances des factures impayées : liste des retards, niveau suivant (rappel, deuxième
 * rappel, dernier avis), texte proposé, envoi en file d'attente et envoi automatique.
 *
 * @phpstan-type Brouillon array{niveau: NiveauRelance, destinataire: string|null, objet: string, message: string}
 */
final class Relances
{
    /** Délai de règlement accordé au deuxième rappel et au dernier avis (jours). */
    public const DELAI_JOURS = 8;

    /**
     * Factures en retard (échéance dépassée, reste à payer), avec le nombre de relances
     * envoyées (ou en cours d'envoi) et la date de la dernière.
     *
     * @return Builder<Facture>
     */
    public function enRetard(?CarbonInterface $today = null, string $recherche = ''): Builder
    {
        $compte = fn ($q) => $q->where('statut', '!=', StatutRelance::Echec->value);

        return Facture::query()
            ->enRetard($today)
            ->search($recherche)
            ->with('client:id,raison_sociale,contact,email,compte_comptable')
            ->withCount(['relances as relances_envoyees' => $compte])
            ->withMax(['relances as derniere_relance' => $compte], 'created_at')
            ->orderBy('echeance')->orderBy('id');
    }

    public function niveau(Facture $facture): NiveauRelance
    {
        $envoyees = $facture->relances_envoyees
            ?? $facture->relances()->where('statut', '!=', StatutRelance::Echec->value)->count();

        return NiveauRelance::apres((int) $envoyees);
    }

    /**
     * Texte proposé pour la prochaine relance (modifiable avant l'envoi).
     *
     * @return Brouillon
     */
    public function brouillon(Facture $facture, ?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::instance($today ?? CarbonImmutable::today());
        $niveau = $this->niveau($facture);
        $client = $facture->client;
        $centre = Centre::current();
        $valeurs = [
            'contact' => $client->contact ?: $client->raison_sociale,
            'client' => $client->raison_sociale,
            'numero' => $facture->numero,
            'date' => Fmt::date($facture->date),
            'echeance' => Fmt::date($facture->echeance),
            'jours' => $facture->joursDeRetard($today),
            'reste' => $facture->reste()->format(),
            'delai' => Fmt::date($today->addDays(self::DELAI_JOURS)),
            'centre' => $centre->nom,
            'telephone' => $centre->telephone ?: $centre->email,
        ];

        $textes = $facture->estMemoire() ? 'relances.niveaux_memoire' : 'relances.niveaux';

        return [
            'niveau' => $niveau,
            'destinataire' => $client->email,
            'objet' => __($textes.'.'.$niveau->value.'.objet', $valeurs),
            'message' => __($textes.'.'.$niveau->value.'.message', $valeurs),
        ];
    }

    /**
     * Enregistre la relance et met son envoi en file d'attente (après validation de la
     * transaction). Le montant cité est le reste à payer du moment.
     */
    public function envoyer(Facture $facture, string $objet, string $message, ?User $par = null, bool $automatique = false): Relance
    {
        $relance = DB::transaction(function () use ($facture, $objet, $message, $par, $automatique) {
            $facture = Facture::query()->whereKey($facture->id)->lockForUpdate()->with('client')->firstOrFail();
            if (! $facture->statut->estOuverte() || ! $facture->reste()->isPositive()) {
                throw new DomainException(__('relances.errors.not_open', ['numero' => $facture->numero]));
            }
            if (blank($facture->client->email)) {
                throw new DomainException(__('relances.errors.no_email', ['client' => $facture->client->raison_sociale]));
            }
            if (trim($objet) === '' || trim($message) === '') {
                throw new DomainException(__('relances.errors.empty'));
            }

            $relance = $facture->relances()->create([
                'niveau' => $this->niveau($facture),
                'canal' => 'email',
                'destinataire' => $facture->client->email,
                'objet' => trim($objet),
                'message' => trim($message),
                'montant' => $facture->reste(),
                'statut' => StatutRelance::EnFile,
                'automatique' => $automatique,
                'envoye_par' => $par?->id,
            ]);

            activity('relances')->performedOn($facture)->causedBy($par)
                ->withProperties(['niveau' => $relance->niveau->value, 'montant' => $relance->montant->millimes, 'automatique' => $automatique])
                ->log(__('relances.log.sent', ['niveau' => $relance->niveau->label()]));

            return $relance;
        });

        EnvoyerRelance::dispatch($relance)->afterCommit();

        return $relance->refresh();
    }

    /**
     * Factures à relancer automatiquement : en retard, client joignable, moins de trois
     * relances, et aucune relance depuis l'intervalle réglé.
     *
     * @return Collection<int, Facture>
     */
    public function aRelancerAutomatiquement(?CarbonInterface $today = null): Collection
    {
        $today = CarbonImmutable::instance($today ?? CarbonImmutable::today());
        $limite = $today->subDays(max(1, (int) config('citywork.relances.intervalle_jours')))->endOfDay();

        return $this->enRetard($today)
            ->whereHas('client', fn ($q) => $q->whereNotNull('email')->where('email', '!=', ''))
            ->get()
            ->filter(fn (Facture $f) => $f->relances_envoyees < 3
                && ($f->derniere_relance === null || CarbonImmutable::parse($f->derniere_relance)->lessThanOrEqualTo($limite)))
            ->values();
    }

    /**
     * @return array{envoyees: int, erreurs: int}
     */
    public function relancerAutomatiquement(?CarbonInterface $today = null): array
    {
        $envoyees = $erreurs = 0;
        foreach ($this->aRelancerAutomatiquement($today) as $facture) {
            $b = $this->brouillon($facture, $today);
            try {
                $this->envoyer($facture, $b['objet'], $b['message'], automatique: true);
                $envoyees++;
            } catch (DomainException) {
                $erreurs++;
            }
        }

        return ['envoyees' => $envoyees, 'erreurs' => $erreurs];
    }
}
