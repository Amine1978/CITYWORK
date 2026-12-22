<?php

namespace App\Actions\Contrats;

use App\Models\Bureau;
use App\Models\Contrat;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Modifie un contrat en cours : formule, période, prix négocié et bureau. La réservation
 * liée au contrat suit la période et le bureau. Changer de formule supprime le prix négocié.
 */
class ModifierContrat
{
    public function __construct(private readonly Reservations $reservations) {}

    /**
     * @param  array{formule_id: int, date_debut: string, date_fin: string, bureau_id?: int|null, prix_mensuel?: string|null}  $data
     */
    public function handle(Contrat $contrat, array $data): Contrat
    {
        if (! $contrat->estRenouvelable()) {
            throw new DomainException(__('contrats.errors.historique'));
        }

        $debut = CarbonImmutable::parse($data['date_debut']);
        $fin = CarbonImmutable::parse($data['date_fin']);
        $changeFormule = (int) $data['formule_id'] !== $contrat->formule_id;
        $prix = $changeFormule ? null : (filled($data['prix_mensuel'] ?? null) ? $data['prix_mensuel'] : null);
        $bureau = filled($data['bureau_id'] ?? null) ? Bureau::query()->findOrFail($data['bureau_id']) : null;

        return DB::transaction(function () use ($contrat, $debut, $fin, $prix, $bureau, $data) {
            $contrat->update([
                'formule_id' => (int) $data['formule_id'],
                'date_debut' => $debut->toDateString(),
                'date_fin' => $fin->toDateString(),
                'prix_mensuel' => $prix,
                'bureau_id' => $bureau?->id,
            ]);

            $occupation = $contrat->occupation()->first();
            if ($bureau === null) {
                $occupation?->delete();
            } elseif ($occupation) {
                $this->reservations->deplacer($occupation, $bureau, $debut, $fin);
            } else {
                $this->reservations->reserver($bureau, $contrat->client, $debut, $fin, $contrat);
            }

            return $contrat->refresh();
        });
    }
}
