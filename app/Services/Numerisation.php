<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Consommation;
use App\Models\Courrier;
use App\Models\Service;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Courrier numérisé : demande (d'office ou par le client), dépôt du scan par l'accueil,
 * facturation selon la formule (incluse, ou service « Numérisation de courrier »), avis.
 */
class Numerisation
{
    public const SERVICE = 'Numérisation de courrier';

    public const DISQUE = 'local';

    /** @var list<string> */
    public const TYPES_FICHIERS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private readonly AvisCourrier $avis) {}

    /** Numérisation incluse dans la formule du contrat en cours du client. */
    public function incluse(Client $client): bool
    {
        return (bool) $client->contratCourant()->with('formule')->first()?->formule?->numerisation_incluse;
    }

    public function service(): ?Service
    {
        return Service::query()->where('nom', self::SERVICE)->first();
    }

    /** Prix HT d'une numérisation pour ce client (zéro si incluse). */
    public function prix(Client $client): Money
    {
        $service = $this->service();

        return $this->incluse($client) || $service === null ? Money::zero() : $service->prix_unitaire;
    }

    public function demander(Courrier $courrier, bool $parClient, bool $contenu = true): Courrier
    {
        if ($courrier->estNumerise()) {
            throw new DomainException(__('courrier.scan.errors.done'));
        }
        if (! $courrier->estARemettre()) {
            throw new DomainException(__('courrier.scan.errors.handed'));
        }
        $courrier->update(['scan_statut' => Courrier::SCAN_DEMANDE, 'scan_contenu' => $contenu, 'scan_demande_le' => now(), 'scan_par_client' => $parClient]);

        return $courrier;
    }

    /**
     * Joint le scan (une ou plusieurs pages), facture si besoin et prévient le client.
     *
     * @param  list<UploadedFile>  $fichiers
     */
    public function joindre(Courrier $courrier, array $fichiers, ?bool $contenu = null, bool $notifier = true): Courrier
    {
        if ($fichiers === []) {
            throw new DomainException(__('courrier.scan.errors.no_file'));
        }
        $chemins = [];
        foreach ($fichiers as $f) {
            $ext = mb_strtolower($f->getClientOriginalExtension() ?: (string) $f->guessExtension());
            if (! in_array($ext, self::TYPES_FICHIERS, true)) {
                throw new DomainException(__('courrier.scan.errors.format'));
            }
        }

        try {
            $courrier = DB::transaction(function () use ($courrier, $fichiers, $contenu, &$chemins) {
                $courrier = Courrier::query()->with('client')->whereKey($courrier->id)->lockForUpdate()->firstOrFail();
                $position = (int) $courrier->fichiers()->max('position');
                foreach ($fichiers as $f) {
                    $ext = mb_strtolower($f->getClientOriginalExtension() ?: (string) $f->guessExtension());
                    $chemin = $f->storeAs('courrier/'.$courrier->client_id.'/'.$courrier->id, Str::uuid()->toString().'.'.$ext, self::DISQUE);
                    if ($chemin === false) {
                        throw new DomainException(__('courrier.scan.errors.storage'));
                    }
                    $chemins[] = $chemin;
                    $courrier->fichiers()->create([
                        'fichier' => $chemin, 'nom_original' => mb_substr($f->getClientOriginalName(), 0, 255),
                        'mime' => (string) ($f->getMimeType() ?: 'application/octet-stream'), 'taille' => (int) $f->getSize(), 'position' => ++$position,
                    ]);
                }
                $premier = ! $courrier->estNumerise();
                $courrier->fill(['scan_statut' => Courrier::SCAN_FAIT, 'numerise_le' => now()]);
                if ($contenu !== null) {
                    $courrier->scan_contenu = $contenu;
                }
                if ($premier && $courrier->consommation_id === null) {
                    $courrier->consommation_id = $this->facturer($courrier)?->id;
                }
                $courrier->save();

                return $courrier;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISQUE)->delete($chemins);
            throw $e;
        }

        if ($notifier) {
            $this->avis->notifier($courrier, AvisCourrier::SCAN);
        }

        return $courrier;
    }

    /**
     * Retire le scan (erreur de pli) : fichiers supprimés, consommation annulée si elle
     * n'est pas encore facturée, retour à « à numériser ».
     */
    public function retirer(Courrier $courrier): void
    {
        DB::transaction(function () use ($courrier) {
            $consommation = $courrier->consommation_id ? Consommation::query()->find($courrier->consommation_id) : null;
            if ($consommation?->facture_id) {
                throw new DomainException(__('courrier.scan.errors.billed'));
            }
            $chemins = $courrier->fichiers()->pluck('fichier')->all();
            $courrier->fichiers()->delete();
            $courrier->update(['scan_statut' => Courrier::SCAN_DEMANDE, 'numerise_le' => null, 'consommation_id' => null]);
            $consommation?->delete();
            DB::afterCommit(fn () => Storage::disk(self::DISQUE)->delete($chemins));
        });
    }

    private function facturer(Courrier $courrier): ?Consommation
    {
        $client = $courrier->client;
        $service = $this->service();
        if ($service === null || $this->incluse($client) || $service->prix_unitaire->isZero()) {
            return null;
        }

        return Consommation::query()->create([
            'client_id' => $client->id, 'service_id' => $service->id, 'date' => CarbonImmutable::today()->toDateString(), 'quantite' => 1,
            'designation' => mb_substr(__('courrier.scan.line', ['type' => $courrier->type->label(), 'date' => Fmt::date($courrier->recu_le)]), 0, 80),
            'unite' => $service->unite, 'prix_unitaire' => $service->prix_unitaire, 'saisi_par' => auth()->id(),
        ]);
    }
}
