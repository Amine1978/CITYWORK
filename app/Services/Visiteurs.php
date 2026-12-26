<?php

namespace App\Services;

use App\Jobs\EnvoyerAvisMobile;
use App\Models\Centre;
use App\Models\Client;
use App\Models\EnvoiNotification;
use App\Models\Visiteur;
use App\Notifications\VisiteurArrive;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Registre des visiteurs : annonce par le client, arrivée (badge du jour, avis au client
 * visité sur ses canaux), départ, annulation ; absents et anonymisation chaque jour.
 */
class Visiteurs
{
    /**
     * Arrivée saisie par l'accueil (visiteur non annoncé).
     *
     * @param  array{client_id: int|null, nom: string, societe?: string|null, telephone?: string|null, piece_type?: string|null, piece_numero?: string|null, motif?: string|null}  $data
     */
    public function enregistrerArrivee(array $data, bool $notifier = true): Visiteur
    {
        $visiteur = DB::transaction(fn () => Visiteur::query()->create($this->nettoyer($data) + [
            'statut' => 'present',
            'arrive_le' => now(),
            'badge' => $this->prochainBadge(),
            'enregistre_par' => auth()->id(),
        ]));
        if ($notifier) {
            $this->notifier($visiteur);
        }

        return $visiteur;
    }

    /**
     * Annonce depuis le portail : le visiteur est attendu à une date et une heure.
     *
     * @param  array{nom: string, societe?: string|null, telephone?: string|null, motif?: string|null}  $data
     */
    public function annoncer(Client $client, array $data, CarbonImmutable $attenduLe): Visiteur
    {
        if ($attenduLe->lt(now()->subHour())) {
            throw new DomainException(__('visiteurs.errors.passe'));
        }

        return Visiteur::query()->create($this->nettoyer($data + ['client_id' => $client->id]) + [
            'statut' => 'annonce',
            'attendu_le' => $attenduLe,
            'annonce_par' => auth()->id(),
        ]);
    }

    /**
     * Arrivée d'un visiteur annoncé : l'accueil complète la pièce d'identité si besoin.
     *
     * @param  array{piece_type?: string|null, piece_numero?: string|null}  $complement
     */
    public function arrivee(Visiteur $visiteur, array $complement = [], bool $notifier = true): void
    {
        if ($visiteur->statut !== 'annonce' && $visiteur->statut !== 'absent') {
            throw new DomainException(__('visiteurs.errors.deja_arrive'));
        }
        DB::transaction(function () use ($visiteur, $complement) {
            $valeurs = array_filter($this->nettoyer($complement), fn ($v) => $v !== null);
            $visiteur->update($valeurs + [
                'statut' => 'present', 'arrive_le' => now(), 'badge' => $this->prochainBadge(), 'enregistre_par' => auth()->id(),
            ]);
        });
        if ($notifier) {
            $this->notifier($visiteur);
        }
    }

    public function depart(Visiteur $visiteur): void
    {
        if ($visiteur->statut !== 'present') {
            throw new DomainException(__('visiteurs.errors.pas_present'));
        }
        $visiteur->update(['statut' => 'parti', 'parti_le' => now()]);
    }

    /** Annulation d'une annonce (client ou accueil). */
    public function annuler(Visiteur $visiteur): void
    {
        if ($visiteur->statut !== 'annonce') {
            throw new DomainException(__('visiteurs.errors.pas_annonce'));
        }
        $visiteur->update(['statut' => 'annule']);
    }

    /**
     * Tâche quotidienne : annonces de la veille ou plus anciennes non honorées → absent ;
     * visiteurs restés « présents » d'un jour précédent → partis (départ non pointé) ;
     * fiches plus anciennes que la durée de conservation → anonymisées.
     *
     * @return array{absents: int, clos: int, anonymises: int}
     */
    public function entretien(): array
    {
        $aujourdhui = CarbonImmutable::today();
        $absents = Visiteur::query()->where('statut', 'annonce')->where('attendu_le', '<', $aujourdhui)->update(['statut' => 'absent']);
        $clos = Visiteur::query()->where('statut', 'present')->where('arrive_le', '<', $aujourdhui)->update(['statut' => 'parti']);
        $limite = $aujourdhui->subMonths(max(1, (int) config('citywork.visiteurs.conservation_mois', 12)));
        $anonymises = Visiteur::query()->whereNull('anonymise_le')->where('created_at', '<', $limite)->update([
            'nom' => __('visiteurs.anonyme'), 'societe' => null, 'telephone' => null, 'piece_type' => null,
            'piece_numero' => null, 'motif' => null, 'anonymise_le' => now(),
        ]);
        if ($anonymises > 0) {
            activity('visiteurs')->withProperties(['nombre' => $anonymises, 'avant' => $limite->toDateString()])->log('Fiches visiteurs anonymisées');
        }

        return ['absents' => $absents, 'clos' => $clos, 'anonymises' => $anonymises];
    }

    /**
     * @return array{presents: int, attendus: int, jour: int, mois: int}
     */
    public function indicateurs(): array
    {
        $aujourdhui = CarbonImmutable::today();

        return [
            'presents' => Visiteur::query()->where('statut', 'present')->count(),
            'attendus' => Visiteur::query()->where('statut', 'annonce')->whereBetween('attendu_le', [$aujourdhui, $aujourdhui->endOfDay()])->count(),
            'jour' => Visiteur::query()->where('arrive_le', '>=', $aujourdhui)->count(),
            'mois' => Visiteur::query()->where('arrive_le', '>=', $aujourdhui->startOfMonth())->count(),
        ];
    }

    /**
     * Avis au client visité sur ses canaux (e-mail, SMS, WhatsApp), inscrits au journal des envois.
     *
     * @return list<string>
     */
    public function notifier(Visiteur $visiteur): array
    {
        $visiteur->loadMissing('client');
        $client = $visiteur->client;
        if ($client === null) {
            return [];
        }
        $canaux = $client->canauxAvis();
        $texte = $this->texte($visiteur);
        foreach ($canaux as $canal) {
            if ($canal === 'email') {
                $this->email($client, $visiteur, $texte);
            } else {
                EnvoyerAvisMobile::dispatch($client->id, null, $canal, (string) $client->mobile, $texte);
            }
        }
        if ($canaux !== []) {
            $visiteur->forceFill(['notifie_le' => now()])->saveQuietly();
        }

        return $canaux;
    }

    public function texte(Visiteur $visiteur): string
    {
        return __('visiteurs.sms', [
            'centre' => Centre::current()->nom,
            'nom' => $visiteur->nom.($visiteur->societe ? ' ('.$visiteur->societe.')' : ''),
            'heure' => ($visiteur->arrive_le ?? now())->format('H:i'),
        ]);
    }

    private function email(Client $client, Visiteur $visiteur, string $texte): void
    {
        $statut = 'envoye';
        $erreur = null;
        try {
            Notification::route('mail', [(string) $client->email => $client->contact ?: $client->raison_sociale])
                ->notify(new VisiteurArrive($visiteur));
        } catch (Throwable $e) {
            [$statut, $erreur] = ['echec', mb_substr($e->getMessage(), 0, 500)];
        }
        EnvoiNotification::query()->create([
            'client_id' => $client->id, 'courrier_id' => null, 'canal' => 'email', 'fournisseur' => (string) config('mail.default'),
            'destinataire' => (string) $client->email, 'message' => $texte, 'statut' => $statut, 'erreur' => $erreur,
        ]);
    }

    /** Numéro de badge du jour (à appeler dans une transaction). */
    private function prochainBadge(): int
    {
        $max = Visiteur::query()->where('arrive_le', '>=', CarbonImmutable::today())->lockForUpdate()->max('badge');

        return (int) $max + 1;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function nettoyer(array $data): array
    {
        $propre = [];
        foreach (['client_id', 'nom', 'societe', 'telephone', 'piece_type', 'piece_numero', 'motif'] as $champ) {
            if (! array_key_exists($champ, $data)) {
                continue;
            }
            $v = $data[$champ];
            $propre[$champ] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        }
        if (isset($propre['piece_numero']) && is_string($propre['piece_numero'])) {
            $propre['piece_numero'] = mb_strtoupper(str_replace(' ', '', $propre['piece_numero']));
        }
        if (array_key_exists('piece_numero', $propre) && $propre['piece_numero'] === null) {
            $propre['piece_type'] = null;
        }

        return $propre;
    }
}
