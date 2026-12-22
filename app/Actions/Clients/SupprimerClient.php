<?php

namespace App\Actions\Clients;

use App\Models\Client;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Supprime un client sans facture ni devis, avec ses contrats, son courrier, ses
 * réservations de bureau et de salle (suppression en cascade).
 */
class SupprimerClient
{
    public function handle(Client $client): void
    {
        if (! $client->canBeDeleted()) {
            throw new DomainException(trans_choice('clients.errors.has_documents', $client->documentsComptablesCount(), ['count' => $client->documentsComptablesCount()]));
        }

        DB::transaction(function () use ($client) {
            $client->occupations()->delete();
            $client->reservationsSalles()->delete();
            $client->courriers()->delete();
            $client->contrats()->update(['precedent_id' => null]);
            $client->contrats()->delete();
            $client->delete();
        });
    }
}
