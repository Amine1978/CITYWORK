<?php

namespace App\Services;

use App\Mail\NouveauProspectMail;
use App\Mail\VisiteMail;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Devis;
use App\Models\Prospect;
use App\Models\ProspectActivite;
use App\Models\Visite;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Suivi des prospects : étapes (colonnes), historique et tâches de relance, visites des
 * locaux (confirmation, rappel la veille, compte rendu), conversion en client.
 */
class Prospects
{
    /**
     * Crée un prospect (saisie, formulaire public ou import) avec sa première activité.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function creer(array $donnees, string $source, ?string $message = null): Prospect
    {
        return DB::transaction(function () use ($donnees, $source, $message) {
            $prospect = Prospect::query()->create($donnees + [
                'source' => $source,
                'position' => $this->finDeColonne('nouveau'),
                'cree_par' => auth()->id(),
            ]);
            $this->journal($prospect, in_array($source, ['formulaire', 'import'], true) ? $source : 'note',
                $message ?? __('prospects.activites.cree', ['source' => $prospect->sourceLabel()]));

            return $prospect;
        });
    }

    /**
     * Demande arrivée par le formulaire public : un prospect en cours avec le même e-mail
     * ou téléphone reçoit la demande dans son historique au lieu d'un doublon.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function demandePublique(array $donnees, string $message): Prospect
    {
        $existant = Prospect::doublon($donnees['email'] ?? null, $donnees['telephone'] ?? null);
        if ($existant !== null) {
            $this->journal($existant, 'formulaire', __('prospects.activites.nouvelle_demande', ['message' => $message]));
            $prospect = $existant;
        } else {
            $prospect = $this->creer($donnees, 'formulaire', __('prospects.activites.formulaire', ['message' => $message]));
        }
        $this->tache($prospect, __('prospects.taches.rappeler_demande'), CarbonImmutable::now()->addHours(4));

        $centre = Centre::current();
        if (filled($centre->email)) {
            $this->envoyer(fn () => Mail::to($centre->email)->queue(new NouveauProspectMail($prospect, $message)));
        }

        return $prospect;
    }

    /**
     * Déplace le prospect vers une étape ouverte (glisser-déposer) et range la colonne.
     *
     * @param  list<int>  $ordre  identifiants de la colonne cible, dans l'ordre
     */
    public function deplacer(Prospect $prospect, string $etape, array $ordre = []): void
    {
        if (! in_array($etape, Prospect::OUVERTES, true)) {
            throw new DomainException(__('prospects.errors.etape'));
        }
        if (! $prospect->estOuvert() && $prospect->etape !== 'perdu') {
            throw new DomainException(__('prospects.errors.ferme'));
        }

        DB::transaction(function () use ($prospect, $etape, $ordre) {
            $avant = $prospect->etape;
            if ($avant !== $etape) {
                $prospect->update(['etape' => $etape, 'perdu_le' => null, 'motif_perte' => null, 'commentaire_perte' => null,
                    'position' => $this->finDeColonne($etape)]);
                $this->journal($prospect, 'etape', __('prospects.activites.etape', ['de' => __('prospects.etapes.'.$avant), 'a' => $prospect->etapeLabel()]));
            }
            foreach ($ordre as $i => $id) {
                Prospect::query()->whereKey($id)->where('etape', $etape)->update(['position' => $i + 1]);
            }
        });
    }

    /** Fait avancer le prospect jusqu'à l'étape donnée, jamais en arrière. */
    public function avancer(Prospect $prospect, string $etape): void
    {
        $ordre = array_flip(Prospect::ETAPES);
        if ($prospect->estOuvert() && $ordre[$etape] > $ordre[$prospect->etape]) {
            $this->deplacer($prospect, $etape);
        }
    }

    public function perdre(Prospect $prospect, string $motif, ?string $commentaire): void
    {
        if (! in_array($motif, Prospect::MOTIFS_PERTE, true) || ! $prospect->estOuvert()) {
            throw new DomainException(__('prospects.errors.ferme'));
        }
        DB::transaction(function () use ($prospect, $motif, $commentaire) {
            $prospect->update(['etape' => 'perdu', 'motif_perte' => $motif, 'commentaire_perte' => $commentaire, 'perdu_le' => now()]);
            $prospect->tachesAFaire()->update(['faite_le' => now()]);
            $this->journal($prospect, 'etape', __('prospects.activites.perdu', ['motif' => __('prospects.motifs.'.$motif)])
                .($commentaire ? ' — '.$commentaire : ''));
        });
    }

    /**
     * Le prospect devient client : ses devis lui sont rattachés et la source est gardée
     * pour mesurer la conversion par canal.
     */
    public function convertir(Prospect $prospect, Client $client): void
    {
        if ($prospect->client_id !== null) {
            throw new DomainException(__('prospects.errors.deja_client'));
        }
        DB::transaction(function () use ($prospect, $client) {
            $prospect->update(['etape' => 'gagne', 'client_id' => $client->id, 'gagne_le' => now(), 'perdu_le' => null, 'motif_perte' => null]);
            Devis::query()->where('prospect_id', $prospect->id)->whereNull('client_id')->update(['client_id' => $client->id]);
            $prospect->tachesAFaire()->update(['faite_le' => now()]);
            $this->journal($prospect, 'etape', __('prospects.activites.gagne', ['client' => $client->raison_sociale, 'compte' => $client->compte_comptable]));
        });
    }

    public function devisCree(Prospect $prospect, Devis $devis): void
    {
        $this->journal($prospect, 'devis', __('prospects.activites.devis', ['numero' => $devis->numero, 'montant' => $devis->net->format()]));
        $this->avancer($prospect, 'devis_envoye');
    }

    public function noter(Prospect $prospect, string $type, string $contenu): ProspectActivite
    {
        if (! in_array($type, ProspectActivite::SAISIES, true)) {
            throw new DomainException(__('prospects.errors.type'));
        }
        $activite = $this->journal($prospect, $type, $contenu);
        if ($type !== 'note') {
            $this->avancer($prospect, 'contacte');
        }

        return $activite;
    }

    public function tache(Prospect $prospect, string $contenu, CarbonImmutable $echeance): ProspectActivite
    {
        return ProspectActivite::query()->create([
            'prospect_id' => $prospect->id, 'type' => 'tache', 'contenu' => $contenu, 'echeance' => $echeance, 'user_id' => auth()->id(),
        ]);
    }

    public function terminerTache(ProspectActivite $tache): void
    {
        if ($tache->type === 'tache') {
            $tache->update(['faite_le' => $tache->faite_le === null ? now() : null]);
        }
    }

    // --- Visites --------------------------------------------------------------

    public function planifierVisite(Prospect $prospect, CarbonImmutable $debut, int $duree, ?int $conseillerId, bool $confirmer): Visite
    {
        if (! $prospect->estOuvert()) {
            throw new DomainException(__('prospects.errors.ferme'));
        }
        $visite = DB::transaction(function () use ($prospect, $debut, $duree, $conseillerId) {
            $visite = Visite::query()->create([
                'prospect_id' => $prospect->id, 'debut' => $debut, 'duree_minutes' => $duree,
                'conseiller_id' => $conseillerId, 'cree_par' => auth()->id(),
            ]);
            $this->journal($prospect, 'visite', __('prospects.activites.visite_planifiee', ['date' => $this->quand($debut)]));
            $this->avancer($prospect, 'visite_prevue');
            if ($prospect->conseiller_id === null && $conseillerId !== null) {
                $prospect->update(['conseiller_id' => $conseillerId]);
            }

            return $visite;
        });
        if ($confirmer) {
            $this->notifierVisite($visite, 'confirmation');
        }

        return $visite;
    }

    public function deplacerVisite(Visite $visite, CarbonImmutable $debut, int $duree, ?int $conseillerId, bool $prevenir): void
    {
        if ($visite->statut !== 'prevue') {
            throw new DomainException(__('prospects.errors.visite_close'));
        }
        $visite->update(['debut' => $debut, 'duree_minutes' => $duree, 'conseiller_id' => $conseillerId, 'rappel_envoye_le' => null]);
        $this->journal($visite->prospect, 'visite', __('prospects.activites.visite_deplacee', ['date' => $this->quand($debut)]));
        if ($prevenir) {
            $this->notifierVisite($visite, 'modification');
        }
    }

    /**
     * Après la visite : faite (compte rendu), ou prospect absent (tâche de relance).
     */
    public function cloreVisite(Visite $visite, string $statut, ?string $compteRendu): void
    {
        if (! in_array($statut, ['faite', 'absent'], true) || $visite->statut !== 'prevue') {
            throw new DomainException(__('prospects.errors.visite_close'));
        }
        DB::transaction(function () use ($visite, $statut, $compteRendu) {
            $visite->update(['statut' => $statut, 'compte_rendu' => $compteRendu]);
            $prospect = $visite->prospect;
            if ($statut === 'faite') {
                $this->journal($prospect, 'visite', __('prospects.activites.visite_faite').($compteRendu ? ' — '.$compteRendu : ''));
                $this->avancer($prospect, 'visite_faite');
                $this->tache($prospect, __('prospects.taches.apres_visite'), CarbonImmutable::now()->addDays(2)->setTime(10, 0));
            } else {
                $this->journal($prospect, 'visite', __('prospects.activites.visite_absent'));
                $this->tache($prospect, __('prospects.taches.absent'), CarbonImmutable::now()->addDay()->setTime(10, 0));
            }
        });
    }

    public function annulerVisite(Visite $visite, bool $prevenir): void
    {
        if ($visite->statut !== 'prevue') {
            throw new DomainException(__('prospects.errors.visite_close'));
        }
        $visite->update(['statut' => 'annulee']);
        $this->journal($visite->prospect, 'visite', __('prospects.activites.visite_annulee', ['date' => $this->quand($visite->debut)]));
        if ($prevenir) {
            $this->notifierVisite($visite, 'annulation');
        }
    }

    /**
     * Rappel la veille des visites prévues demain (commande quotidienne).
     *
     * @return int nombre de rappels envoyés
     */
    public function rappels(?CarbonImmutable $maintenant = null): int
    {
        $demain = ($maintenant ?? CarbonImmutable::now())->setTimezone('Africa/Tunis')->addDay();
        $visites = Visite::query()->with('prospect')->where('statut', 'prevue')->whereNull('rappel_envoye_le')
            ->whereBetween('debut', [$demain->startOfDay()->setTimezone(config('app.timezone')), $demain->endOfDay()->setTimezone(config('app.timezone'))])->get();
        $n = 0;
        foreach ($visites as $visite) {
            if (filled($visite->prospect->email) && $this->notifierVisite($visite, 'rappel')) {
                $visite->update(['rappel_envoye_le' => now()]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * Statistiques de conversion par source sur une période (prospects reçus depuis, jusqu'à).
     *
     * @return array{sources: list<array{source: string, total: int, gagnes: int, perdus: int, taux: int|null}>, total: int, gagnes: int, perdus: int, taux: int|null, delai_jours: int|null, visites: int, absents: int}
     */
    public function statistiques(CarbonImmutable $depuis, ?CarbonImmutable $jusqua = null): array
    {
        $jusqua ??= CarbonImmutable::now()->addYears(10);
        $lignes = Prospect::query()->whereBetween('created_at', [$depuis, $jusqua])
            ->selectRaw("source, count(*) as total, sum(etape = 'gagne') as gagnes, sum(etape = 'perdu') as perdus")
            ->groupBy('source')->toBase()->get();
        $taux = fn (int $g, int $p) => $g + $p > 0 ? (int) round($g * 100 / ($g + $p)) : null;
        $sources = $lignes->map(fn ($l) => [
            'source' => (string) $l->source, 'total' => (int) $l->total, 'gagnes' => (int) $l->gagnes, 'perdus' => (int) $l->perdus,
            'taux' => $taux((int) $l->gagnes, (int) $l->perdus),
        ])->sortByDesc('total')->values()->all();
        $g = array_sum(array_column($sources, 'gagnes'));
        $p = array_sum(array_column($sources, 'perdus'));
        $delais = Prospect::query()->whereBetween('created_at', [$depuis, $jusqua])->whereNotNull('gagne_le')->get(['created_at', 'gagne_le'])
            ->map(fn (Prospect $x) => (int) $x->created_at->diffInDays($x->gagne_le));
        $visites = Visite::query()->whereBetween('debut', [$depuis, $jusqua])->whereIn('statut', ['faite', 'absent'])->selectRaw("count(*) as n, sum(statut = 'absent') as absents")->toBase()->first();

        return [
            'sources' => $sources,
            'total' => array_sum(array_column($sources, 'total')),
            'gagnes' => $g,
            'perdus' => $p,
            'taux' => $taux($g, $p),
            'delai_jours' => $delais->isEmpty() ? null : (int) round($delais->avg()),
            'visites' => (int) ($visites->n ?? 0),
            'absents' => (int) ($visites->absents ?? 0),
        ];
    }

    public function journal(Prospect $prospect, string $type, string $contenu): ProspectActivite
    {
        $prospect->touch();

        return ProspectActivite::query()->create([
            'prospect_id' => $prospect->id, 'type' => $type, 'contenu' => $contenu, 'user_id' => auth()->id(),
        ]);
    }

    /**
     * E-mail au prospect avec l'invitation de calendrier. Renvoie faux sans e-mail ou en
     * cas d'échec d'envoi (la visite reste enregistrée).
     */
    private function notifierVisite(Visite $visite, string $type): bool
    {
        $email = $visite->prospect->email;
        if (! filled($email)) {
            return false;
        }
        $ok = $this->envoyer(fn () => Mail::to($email)->send(new VisiteMail($visite, $type)));
        if ($ok && in_array($type, ['confirmation', 'modification'], true)) {
            $visite->update(['confirmation_envoyee_le' => now()]);
        }
        if ($ok) {
            $this->journal($visite->prospect, 'email', __('prospects.activites.mail_'.$type, ['email' => $email]));
        }

        return $ok;
    }

    private function envoyer(callable $envoi): bool
    {
        try {
            $envoi();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function finDeColonne(string $etape): int
    {
        return (int) Prospect::query()->where('etape', $etape)->max('position') + 1;
    }

    private function quand(CarbonImmutable $d): string
    {
        return $d->setTimezone('Africa/Tunis')->format('d/m/Y H:i');
    }
}
