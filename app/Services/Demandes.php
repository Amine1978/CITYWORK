<?php

namespace App\Services;

use App\Mail\DemandeMail;
use App\Mail\NouvelleDemandeMail;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Demande;
use App\Models\DemandeCategorie;
use App\Models\DemandeMessage;
use App\Models\Service;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Demandes et incidents : création (portail ou accueil), prise en charge, échanges,
 * résolution (avec facturation éventuelle d'un service), confirmation et note du client.
 * Le client est prévenu par e-mail à chaque étape qui le concerne.
 */
class Demandes
{
    public function __construct(private readonly Consommations $consommations) {}

    public function creer(Client $client, DemandeCategorie $categorie, string $titre, string $description, ?string $lieu, string $origine, ?string $priorite = null): Demande
    {
        $priorite = in_array($priorite, DemandeCategorie::PRIORITES, true) ? $priorite : $categorie->priorite;
        $demande = Demande::query()->create([
            'client_id' => $client->id,
            'categorie_id' => $categorie->id,
            'titre' => $titre,
            'description' => $description,
            'lieu' => $lieu,
            'priorite' => $priorite,
            'origine' => $origine === 'portail' ? 'portail' : 'accueil',
            'echeance' => CarbonImmutable::now()->addHours($categorie->delai_heures),
            'cree_par' => auth()->id(),
        ]);

        $this->ecrireAuClient($demande, 'recue');
        if ($demande->origine === 'portail') {
            $this->prevenirCentre($demande, 'nouvelle');
        }

        return $demande;
    }

    public function prendreEnCharge(Demande $demande, ?int $assigneeId): void
    {
        $this->verifierOuverte($demande);
        $premiere = $demande->prise_en_charge_le === null;
        $demande->update([
            'statut' => 'en_cours',
            'assignee_id' => $assigneeId ?? $demande->assignee_id ?? auth()->id(),
            'prise_en_charge_le' => $demande->prise_en_charge_le ?? now(),
        ]);
        if ($premiere) {
            $this->ecrireAuClient($demande, 'prise_en_charge');
        }
    }

    /**
     * Réponse du personnel : visible du client (e-mail), ou note interne. « En attente »
     * signale qu'une réponse du client est nécessaire.
     */
    public function repondre(Demande $demande, string $contenu, bool $interne, bool $attenteClient = false): DemandeMessage
    {
        if ($demande->statut === 'fermee') {
            throw new DomainException(__('demandes.errors.fermee'));
        }

        return DB::transaction(function () use ($demande, $contenu, $interne, $attenteClient) {
            $message = $demande->messages()->create(['user_id' => auth()->id(), 'interne' => $interne, 'contenu' => $contenu]);
            if (! $interne) {
                $demande->update([
                    'statut' => $attenteClient ? 'attente' : ($demande->statut === 'nouvelle' || $demande->statut === 'attente' ? 'en_cours' : $demande->statut),
                    'prise_en_charge_le' => $demande->prise_en_charge_le ?? now(),
                    'assignee_id' => $demande->assignee_id ?? auth()->id(),
                ]);
                $this->ecrireAuClient($demande, 'reponse', $contenu);
            }

            return $message;
        });
    }

    /** Message du client depuis le portail : la demande revient au centre. */
    public function messageClient(Demande $demande, string $contenu): DemandeMessage
    {
        if (! $demande->estOuverte()) {
            throw new DomainException(__('demandes.errors.close_client'));
        }
        $message = $demande->messages()->create(['user_id' => auth()->id(), 'du_client' => true, 'contenu' => $contenu]);
        if ($demande->statut === 'attente') {
            $demande->update(['statut' => 'en_cours']);
        }
        $this->prevenirCentre($demande, 'message', $contenu);

        return $message;
    }

    /**
     * Résolution : message au client et, si besoin, intervention facturée (consommation à
     * facturer avec les services, à la prochaine facture du client).
     */
    public function resoudre(Demande $demande, string $message, ?Service $service = null, int $quantite = 1, ?Money $prix = null): void
    {
        $this->verifierOuverte($demande);

        DB::transaction(function () use ($demande, $message, $service, $quantite, $prix) {
            $consommation = null;
            if ($service !== null) {
                $consommation = $this->consommations->enregistrer([
                    'client_id' => $demande->client_id,
                    'service_id' => $service->id,
                    'date' => CarbonImmutable::today()->toDateString(),
                    'quantite' => $quantite,
                    'prix_unitaire' => $prix,
                    'note' => __('demandes.facturation.note', ['reference' => $demande->reference()]),
                ]);
            }
            $demande->messages()->create(['user_id' => auth()->id(), 'contenu' => $message]);
            $demande->update([
                'statut' => 'resolue',
                'resolue_le' => now(),
                'prise_en_charge_le' => $demande->prise_en_charge_le ?? now(),
                'assignee_id' => $demande->assignee_id ?? auth()->id(),
                'consommation_id' => $consommation?->id,
            ]);
        });

        $this->ecrireAuClient($demande, 'resolue', $message);
    }

    /** Le client confirme la résolution et peut la noter (1 à 5). */
    public function confirmer(Demande $demande, ?int $note, ?string $commentaire): void
    {
        if ($demande->statut !== 'resolue') {
            throw new DomainException(__('demandes.errors.pas_resolue'));
        }
        $demande->update([
            'statut' => 'fermee',
            'fermee_le' => now(),
            'note' => $note !== null ? max(1, min(5, $note)) : null,
            'commentaire_note' => $commentaire,
        ]);
    }

    /** Le client signale que le problème persiste : la demande repart, avec un nouveau délai. */
    public function rouvrir(Demande $demande, string $motif): void
    {
        if ($demande->statut !== 'resolue') {
            throw new DomainException(__('demandes.errors.pas_resolue'));
        }
        DB::transaction(function () use ($demande, $motif) {
            $demande->messages()->create(['user_id' => auth()->id(), 'du_client' => true, 'contenu' => __('demandes.rouverte_message', ['motif' => $motif])]);
            $demande->update([
                'statut' => 'en_cours',
                'resolue_le' => null,
                'echeance' => CarbonImmutable::now()->addHours($demande->categorie->delai_heures),
            ]);
        });
        $this->prevenirCentre($demande, 'rouverte', $motif);
    }

    /** Fermeture par le personnel (sans suite, doublon, ou résolue sans réponse du client). */
    public function fermer(Demande $demande): void
    {
        if ($demande->statut === 'fermee') {
            return;
        }
        $demande->update(['statut' => 'fermee', 'fermee_le' => now(), 'resolue_le' => $demande->resolue_le ?? now()]);
    }

    /**
     * Indicateurs : demandes ouvertes, en retard, délai moyen de résolution et note moyenne
     * sur les 90 derniers jours.
     *
     * @return array{ouvertes: int, retard: int, delai_heures: int|null, note: float|null, notes: int}
     */
    public function indicateurs(): array
    {
        $depuis = CarbonImmutable::now()->subDays(90);
        $resolues = Demande::query()->whereNotNull('resolue_le')->where('created_at', '>=', $depuis)->get(['created_at', 'resolue_le']);
        $notes = Demande::query()->whereNotNull('note')->where('created_at', '>=', $depuis)->pluck('note');

        return [
            'ouvertes' => Demande::query()->whereIn('statut', Demande::OUVERTS)->count(),
            'retard' => Demande::query()->enRetard()->count(),
            'delai_heures' => $resolues->isEmpty() ? null : (int) round($resolues->avg(fn (Demande $d) => $d->created_at->diffInMinutes($d->resolue_le)) / 60),
            'note' => $notes->isEmpty() ? null : round((float) $notes->avg(), 1),
            'notes' => $notes->count(),
        ];
    }

    private function verifierOuverte(Demande $demande): void
    {
        if (! $demande->estOuverte()) {
            throw new DomainException(__('demandes.errors.close'));
        }
    }

    /**
     * @param  'recue'|'prise_en_charge'|'reponse'|'resolue'  $type
     */
    private function ecrireAuClient(Demande $demande, string $type, ?string $message = null): void
    {
        $destinataires = $this->adressesClient($demande->client);
        if ($destinataires === []) {
            return;
        }
        $this->envoyer(fn () => Mail::to($destinataires)->queue(new DemandeMail($demande, $type, $message)));
    }

    /**
     * @param  'nouvelle'|'message'|'rouverte'  $type
     */
    private function prevenirCentre(Demande $demande, string $type, ?string $message = null): void
    {
        $email = $demande->assignee !== null ? $demande->assignee->email : Centre::current()->email;
        if (filled($email)) {
            $this->envoyer(fn () => Mail::to($email)->queue(new NouvelleDemandeMail($demande, $type, $message)));
        }
    }

    /**
     * E-mail du client, sinon ceux de ses comptes du portail.
     *
     * @return list<string>
     */
    private function adressesClient(Client $client): array
    {
        if (filled($client->email)) {
            return [(string) $client->email];
        }

        return User::query()->where('client_id', $client->id)->where('is_active', true)->pluck('email')->filter()->values()->all();
    }

    private function envoyer(callable $envoi): void
    {
        try {
            $envoi();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
