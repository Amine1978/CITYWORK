<?php

namespace App\Actions\Clients;

use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Services\ComptesClients;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Crée un client, son premier contrat et, le cas échéant, la réservation de son bureau.
 * Tout ou rien : si le bureau n'est plus libre, rien n'est enregistré.
 */
class CreerClient
{
    public function __construct(
        private readonly ComptesClients $comptes,
        private readonly Reservations $reservations,
    ) {}

    /**
     * @param  array<string, mixed>  $client  Champs du client (compte_comptable vide = numéro automatique).
     * @param  array{formule_id: int, date_debut: string, date_fin: string, bureau_id?: int|null, prix_mensuel?: string|null}  $contrat
     */
    public function handle(array $client, array $contrat): Client
    {
        $automatique = blank($client['compte_comptable'] ?? null);

        // Deux créations simultanées peuvent viser le même numéro : on réessaie.
        for ($essai = 1; ; $essai++) {
            try {
                return DB::transaction(function () use ($client, $contrat, $automatique) {
                    if ($automatique) {
                        $client['compte_comptable'] = $this->comptes->suivant();
                    }

                    $nouveau = Client::query()->create($client);

                    $debut = CarbonImmutable::parse($contrat['date_debut']);
                    $fin = CarbonImmutable::parse($contrat['date_fin']);
                    $bureau = filled($contrat['bureau_id'] ?? null) ? Bureau::query()->findOrFail($contrat['bureau_id']) : null;

                    $c = Contrat::query()->create([
                        'client_id' => $nouveau->id,
                        'formule_id' => $contrat['formule_id'],
                        'bureau_id' => $bureau?->id,
                        'date_debut' => $debut->toDateString(),
                        'date_fin' => $fin->toDateString(),
                        'prix_mensuel' => filled($contrat['prix_mensuel'] ?? null) ? $contrat['prix_mensuel'] : null,
                    ]);

                    if ($bureau) {
                        $this->reservations->reserver($bureau, $nouveau, $debut, $fin, $c);
                    }

                    return $nouveau;
                });
            } catch (UniqueConstraintViolationException $e) {
                if (! $automatique || $essai >= 3) {
                    throw $e;
                }
            }
        }
    }
}
