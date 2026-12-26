<?php

namespace App\Exports\Feuilles;

use App\Models\Visiteur;
use Illuminate\Support\Collection;

/**
 * Registre des visiteurs sur une période (sans numéro de pièce d'identité ni téléphone).
 */
final class VisiteursFeuille extends Feuille
{
    /**
     * @param  Collection<int, Visiteur>  $visiteurs
     */
    public function __construct(private readonly Collection $visiteurs) {}

    public function title(): string
    {
        return __('visiteurs.export.feuille');
    }

    protected function colonnes(): array
    {
        $c = fn (string $cle) => __('visiteurs.fields.'.$cle);

        return [
            [__('visiteurs.fields.attendu_le'), 'date'], [$c('arrive_le'), 'texte'], [$c('parti_le'), 'texte'], [$c('nom'), 'texte'],
            [$c('societe'), 'texte'], [$c('client_id'), 'texte'], [$c('motif'), 'texte'], [$c('badge'), 'texte'], [$c('statut'), 'texte'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->visiteurs as $v) {
            yield [
                ($v->arrive_le ?? $v->attendu_le ?? $v->created_at)->startOfDay(),
                $v->arrive_le?->format('H:i'), $v->parti_le?->format('H:i'), $v->nom, $v->societe,
                $v->client !== null ? $v->client->raison_sociale : __('visiteurs.centre'), $v->motif, $v->badgeLibelle(), $v->statutLabel(),
            ];
        }
    }
}
