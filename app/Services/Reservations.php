<?php

namespace App\Services;

use App\Exceptions\BureauIndisponible;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Occupation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Réservations de bureaux : jamais deux réservations qui se chevauchent sur un même
 * bureau (bornes incluses). Le bureau est verrouillé (lockForUpdate) pendant la
 * vérification pour qu'une réservation simultanée ne passe pas entre les mailles.
 */
class Reservations
{
    public function conflit(int $bureauId, CarbonInterface $du, CarbonInterface $au, ?int $ignorer = null): ?Occupation
    {
        return Occupation::query()
            ->with(['client:id,raison_sociale', 'bureau:id,intitule'])
            ->where('bureau_id', $bureauId)
            ->chevauche($du, $au)
            ->when($ignorer, fn ($q) => $q->whereKeyNot($ignorer))
            ->orderBy('du')
            ->first();
    }

    /**
     * Bureaux entièrement libres sur la période.
     *
     * @return Collection<int, Bureau>
     */
    public function libres(CarbonInterface $du, CarbonInterface $au, ?int $ignorer = null): Collection
    {
        return Bureau::query()
            ->whereDoesntHave('occupations', fn ($q) => $q->chevauche($du, $au)->when($ignorer, fn ($q) => $q->whereKeyNot($ignorer)))
            ->ordered()
            ->get();
    }

    /**
     * @throws BureauIndisponible
     */
    public function reserver(Bureau $bureau, Client $client, CarbonInterface $du, CarbonInterface $au, ?Contrat $contrat = null): Occupation
    {
        $this->assertPeriode($du, $au);

        return DB::transaction(function () use ($bureau, $client, $du, $au, $contrat) {
            $this->verrouiller($bureau->id);
            $this->assertLibre($bureau->id, $du, $au);

            return Occupation::query()->create([
                'bureau_id' => $bureau->id,
                'client_id' => $client->id,
                'contrat_id' => $contrat?->id,
                'du' => $du->toDateString(),
                'au' => $au->toDateString(),
            ]);
        });
    }

    /**
     * Change le bureau ou la période d'une réservation existante.
     *
     * @throws BureauIndisponible
     */
    public function deplacer(Occupation $occupation, Bureau $bureau, CarbonInterface $du, CarbonInterface $au): Occupation
    {
        $this->assertPeriode($du, $au);

        return DB::transaction(function () use ($occupation, $bureau, $du, $au) {
            $this->verrouiller($bureau->id);
            $this->assertLibre($bureau->id, $du, $au, $occupation->id);

            $occupation->update(['bureau_id' => $bureau->id, 'du' => $du->toDateString(), 'au' => $au->toDateString()]);

            return $occupation;
        });
    }

    /**
     * Libère le bureau : une réservation déjà commencée se termine la veille (l'historique
     * est conservé), une réservation future est supprimée. Retourne null si supprimée.
     */
    public function liberer(Occupation $occupation, ?CarbonInterface $aujourdhui = null): ?Occupation
    {
        $aujourdhui = CarbonImmutable::parse(($aujourdhui ?? today())->toDateString());

        if ($occupation->du->lessThan($aujourdhui)) {
            $veille = $aujourdhui->subDay();
            if ($occupation->au->greaterThan($veille)) {
                $occupation->update(['au' => $veille->toDateString()]);
            }

            return $occupation;
        }

        $occupation->delete();

        return null;
    }

    private function verrouiller(int $bureauId): void
    {
        Bureau::query()->whereKey($bureauId)->lockForUpdate()->firstOrFail();
    }

    private function assertLibre(int $bureauId, CarbonInterface $du, CarbonInterface $au, ?int $ignorer = null): void
    {
        if ($conflit = $this->conflit($bureauId, $du, $au, $ignorer)) {
            throw new BureauIndisponible($conflit);
        }
    }

    private function assertPeriode(CarbonInterface $du, CarbonInterface $au): void
    {
        if ($au->lessThan($du)) {
            throw new InvalidArgumentException(__('bureaux.errors.periode'));
        }
    }
}
