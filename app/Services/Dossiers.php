<?php

namespace App\Services;

use App\Enums\StatutContrat;
use App\Mail\DossierRelanceMail;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\DossierPiece;
use App\Models\Formule;
use App\Models\PieceType;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dossier de domiciliation : état de chaque pièce demandée (manquante, en attente, refusée,
 * validée, bientôt expirée, expirée), dépôt, validation, refus et relances du client.
 *
 * @phpstan-type Ligne array{type: PieceType, statut: string, piece: DossierPiece|null, attente: DossierPiece|null, refusee: DossierPiece|null, historique: Collection<int, DossierPiece>}
 * @phpstan-type Etat array{lignes: list<Ligne>, complet: bool, manquantes: int, attente: int, expirees: int, bientot: int, obligatoires: int, valides: int}
 */
class Dossiers
{
    public const DISQUE = 'local';

    public const MANQUANTE = 'manquante';

    public const EN_ATTENTE = 'en_attente';

    public const REFUSEE = 'refusee';

    public const VALIDEE = 'validee';

    public const BIENTOT = 'bientot';

    public const EXPIREE = 'expiree';

    /**
     * Catalogue et formules de domiciliation, lus une fois par requête (service « scoped »).
     *
     * @var \Illuminate\Database\Eloquent\Collection<int, PieceType>|null
     */
    private ?\Illuminate\Database\Eloquent\Collection $types = null;

    /** @var list<int>|null */
    private ?array $formulesDomiciliation = null;

    /** @var list<string> */
    public const TYPES_FICHIERS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    /** Après une modification du catalogue ou des formules. */
    public function oublier(): void
    {
        $this->types = null;
        $this->formulesDomiciliation = null;
    }

    /**
     * Client concerné : un contrat de domiciliation en cours ou à venir.
     */
    public function concerne(Client $client): bool
    {
        return $this->contratsDomiciliation()->where('client_id', $client->id)->exists();
    }

    /**
     * Identifiants des clients domiciliés (contrat de domiciliation en cours ou à venir).
     *
     * @return list<int>
     */
    public function clientsConcernes(): array
    {
        return array_values(array_unique($this->contratsDomiciliation()->pluck('client_id')->map(fn ($id) => (int) $id)->all()));
    }

    /**
     * @return Builder<Contrat>
     */
    private function contratsDomiciliation(): Builder
    {
        $formules = $this->formulesDomiciliation ??= array_values(Formule::query()->get()->filter->estDomiciliation()->pluck('id')->all());

        return Contrat::query()->whereIn('formule_id', $formules ?: [0])
            ->whereIn('statut', [StatutContrat::Actif->value, StatutContrat::Resilie->value, StatutContrat::Modifie->value])
            ->whereDate('date_fin', '>=', CarbonImmutable::today()->toDateString());
    }

    /**
     * État du dossier : une ligne par pièce demandée à ce client.
     *
     * @param  Collection<int, PieceType>|null  $types  catalogue déjà chargé (listes)
     * @return Etat
     */
    public function etat(Client $client, ?Collection $types = null, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $alerte = $today->addDays((int) config('citywork.dossier.alerte_jours'));
        $types = ($types ?? ($this->types ??= PieceType::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get()))
            ->filter(fn (PieceType $t) => in_array($t->pour, ['tous', $client->personne], true));
        $pieces = $client->relationLoaded('piecesDossier')
            ? $client->piecesDossier
            : $client->piecesDossier()->get();
        $parType = $pieces->sortByDesc('id')->groupBy('piece_type_id');

        $lignes = [];
        $etat = ['complet' => true, 'manquantes' => 0, 'attente' => 0, 'expirees' => 0, 'bientot' => 0, 'obligatoires' => 0, 'valides' => 0];
        foreach ($types as $type) {
            /** @var Collection<int, DossierPiece> $historique */
            $historique = $parType->get($type->id, collect())->values();
            $validee = $historique->first(fn (DossierPiece $p) => $p->statut === DossierPiece::VALIDEE);
            $attente = $historique->first(fn (DossierPiece $p) => $p->statut === DossierPiece::EN_ATTENTE);
            $refusee = $historique->first();
            $refusee = $refusee?->statut === DossierPiece::REFUSEE ? $refusee : null;

            $statut = match (true) {
                $validee !== null && $validee->estExpiree($today) => self::EXPIREE,
                $validee !== null && $validee->expire_le !== null && $validee->expire_le->lte($alerte) => self::BIENTOT,
                $validee !== null => self::VALIDEE,
                $attente !== null => self::EN_ATTENTE,
                $refusee !== null => self::REFUSEE,
                default => self::MANQUANTE,
            };
            $lignes[] = ['type' => $type, 'statut' => $statut, 'piece' => $validee, 'attente' => $attente, 'refusee' => $refusee, 'historique' => $historique];

            $etat['attente'] += $attente !== null ? 1 : 0;
            if ($statut === self::EXPIREE) {
                $etat['expirees']++;
            } elseif ($statut === self::BIENTOT) {
                $etat['bientot']++;
            }
            if ($type->obligatoire) {
                $etat['obligatoires']++;
                if (in_array($statut, [self::VALIDEE, self::BIENTOT], true)) {
                    $etat['valides']++;
                } else {
                    $etat['complet'] = false;
                    $etat['manquantes'] += in_array($statut, [self::MANQUANTE, self::REFUSEE, self::EN_ATTENTE], true) ? 1 : 0;
                }
            }
        }

        return ['lignes' => $lignes] + $etat;
    }

    public function complet(Client|int $client): bool
    {
        $client = $client instanceof Client ? $client : Client::query()->findOrFail($client);

        return $this->etat($client)['complet'];
    }

    /**
     * Dépose une pièce. Par le centre : validée d'office ; par le client : en attente.
     */
    public function deposer(Client $client, PieceType $type, UploadedFile $fichier, ?CarbonImmutable $delivreLe, ?CarbonImmutable $expireLe, bool $parClient): DossierPiece
    {
        if (! $type->actif || ! in_array($type->pour, ['tous', $client->personne], true)) {
            throw new DomainException(__('dossiers.errors.type'));
        }
        $extension = mb_strtolower($fichier->getClientOriginalExtension() ?: (string) $fichier->guessExtension());
        if (! in_array($extension, self::TYPES_FICHIERS, true)) {
            throw new DomainException(__('dossiers.errors.format'));
        }
        $expireLe ??= $delivreLe && $type->validite_mois ? $delivreLe->addMonthsNoOverflow($type->validite_mois) : null;
        if ($delivreLe && $expireLe && $expireLe->lt($delivreLe)) {
            throw new DomainException(__('dossiers.errors.dates'));
        }

        $chemin = $fichier->storeAs('dossiers/'.$client->id, Str::uuid()->toString().'.'.$extension, self::DISQUE);
        if ($chemin === false) {
            throw new DomainException(__('dossiers.errors.storage'));
        }

        try {
            return DB::transaction(function () use ($client, $type, $fichier, $chemin, $delivreLe, $expireLe, $parClient) {
                $piece = DossierPiece::query()->create([
                    'client_id' => $client->id, 'piece_type_id' => $type->id, 'fichier' => $chemin,
                    'nom_original' => mb_substr($fichier->getClientOriginalName(), 0, 255), 'mime' => (string) ($fichier->getMimeType() ?: 'application/octet-stream'),
                    'taille' => (int) $fichier->getSize(), 'delivre_le' => $delivreLe, 'expire_le' => $expireLe,
                    'par_client' => $parClient, 'depose_par' => auth()->id(),
                ]);
                if (! $parClient) {
                    $this->valider($piece, $expireLe);
                } else {
                    // Une nouvelle pièce du client remplace celle qui attendait encore.
                    DossierPiece::query()->where('client_id', $client->id)->where('piece_type_id', $type->id)
                        ->where('statut', DossierPiece::EN_ATTENTE)->whereKeyNot($piece->id)->get()
                        ->each(fn (DossierPiece $p) => $this->supprimer($p));
                }

                return $piece;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISQUE)->delete($chemin);
            throw $e;
        }
    }

    public function valider(DossierPiece $piece, ?CarbonImmutable $expireLe): DossierPiece
    {
        if ($piece->statut === DossierPiece::VALIDEE && $piece->valide_le !== null) {
            throw new DomainException(__('dossiers.errors.already'));
        }
        $piece->update([
            'statut' => DossierPiece::VALIDEE, 'expire_le' => $expireLe, 'motif_refus' => null,
            'valide_par' => auth()->id(), 'valide_le' => now(),
        ]);

        return $piece;
    }

    public function refuser(DossierPiece $piece, string $motif): DossierPiece
    {
        if ($piece->statut !== DossierPiece::EN_ATTENTE) {
            throw new DomainException(__('dossiers.errors.not_pending'));
        }
        $piece->update(['statut' => DossierPiece::REFUSEE, 'motif_refus' => mb_substr(trim($motif), 0, 255), 'valide_par' => auth()->id(), 'valide_le' => now()]);

        return $piece;
    }

    /**
     * Supprime une pièce qui n'est pas validée (en attente ou refusée) et son fichier. Une
     * pièce validée reste au dossier : on la remplace par une nouvelle.
     */
    public function supprimer(DossierPiece $piece): void
    {
        if ($piece->statut === DossierPiece::VALIDEE) {
            throw new DomainException(__('dossiers.errors.validated'));
        }
        $chemin = $piece->fichier;
        $piece->delete();
        Storage::disk(self::DISQUE)->delete($chemin);
    }

    /**
     * Pièces à demander au client : manquantes, refusées, expirées ou bientôt expirées.
     *
     * @return list<array{nom: string, statut: string, expire_le: CarbonImmutable|null, motif: string|null}>
     */
    public function aFournir(Client $client): array
    {
        $out = [];
        foreach ($this->etat($client)['lignes'] as $l) {
            $aDemander = in_array($l['statut'], [self::EXPIREE, self::BIENTOT, self::REFUSEE], true)
                || ($l['statut'] === self::MANQUANTE && $l['type']->obligatoire);
            if ($aDemander) {
                $out[] = ['nom' => $l['type']->nom, 'statut' => $l['statut'], 'expire_le' => $l['piece']?->expire_le, 'motif' => $l['refusee']?->motif_refus];
            }
        }

        return $out;
    }

    /**
     * Relance le client par e-mail (liste des pièces à fournir ou à renouveler).
     */
    public function relancer(Client $client): int
    {
        if (blank($client->email)) {
            throw new DomainException(__('dossiers.errors.no_email'));
        }
        $pieces = $this->aFournir($client);
        if ($pieces === []) {
            throw new DomainException(__('dossiers.errors.nothing'));
        }
        Mail::to((string) $client->email)->send(new DossierRelanceMail($client, $pieces));
        $client->forceFill(['dossier_relance_le' => CarbonImmutable::today()])->saveQuietly();
        activity('dossiers')->performedOn($client)->log(__('dossiers.log.reminded', ['count' => count($pieces)]));

        return count($pieces);
    }

    /**
     * Relances automatiques : clients domiciliés avec des pièces à fournir, pas relancés
     * depuis N jours.
     *
     * @return array{relances: int, ignores: int}
     */
    public function relancesAutomatiques(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $limite = $today->subDays((int) config('citywork.dossier.relance_jours'));
        $r = ['relances' => 0, 'ignores' => 0];
        Client::query()->whereIn('id', $this->clientsConcernes())->whereNotNull('email')
            ->where(fn ($q) => $q->whereNull('dossier_relance_le')->orWhereDate('dossier_relance_le', '<=', $limite->toDateString()))
            ->with('piecesDossier')->each(function (Client $client) use (&$r) {
                if ($this->aFournir($client) === []) {
                    $r['ignores']++;

                    return;
                }
                $this->relancer($client);
                $r['relances']++;
            });

        return $r;
    }
}
