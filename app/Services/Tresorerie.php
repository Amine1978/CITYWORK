<?php

namespace App\Services;

use App\Enums\ModeReglement;
use App\Models\Centre;
use App\Models\Reglement;
use App\Support\Fmt;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lectures de trésorerie : journal de caisse (règlements d'une période) et chèques et
 * traites à encaisser.
 *
 * @phpstan-type ParMode array{mode: ModeReglement, nombre: int, montant: Money}
 * @phpstan-type Indicateurs array{nombre: int, montant: Money, retard: int, montant_retard: Money, cheques: int, traites: int}
 */
final class Tresorerie
{
    /**
     * Règlements de la période, dans l'ordre du journal (date puis saisie).
     *
     * @return Builder<Reglement>
     */
    public function journal(CarbonInterface $du, CarbonInterface $au, ?ModeReglement $mode = null, string $recherche = ''): Builder
    {
        $recherche = trim($recherche);

        return Reglement::query()
            ->whereBetween('date', [$du->toDateString(), $au->toDateString()])
            ->when($mode, fn (Builder $q) => $q->where('mode', $mode?->value))
            ->when($recherche !== '', function (Builder $q) use ($recherche) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $recherche).'%';
                $q->where(fn (Builder $w) => $w->where('reference', 'like', $like)
                    ->orWhere('numero', 'like', $like)
                    ->orWhere('banque', 'like', $like)
                    ->orWhereHas('facture', fn (Builder $f) => $f->search($recherche)));
            })
            ->with(['facture:id,numero,client_id', 'facture.client:id,raison_sociale,compte_comptable'])
            ->orderBy('date')->orderBy('id');
    }

    /**
     * Totaux par mode, dans l'ordre des modes (modes sans règlement compris, à zéro).
     *
     * @return Collection<int, ParMode>
     */
    public function parMode(CarbonInterface $du, CarbonInterface $au, ?ModeReglement $mode = null, string $recherche = ''): Collection
    {
        $sommes = $this->journal($du, $au, $mode, $recherche)
            ->reorder()->setEagerLoads([])
            ->select('mode', DB::raw('count(*) as nombre'), DB::raw('sum(montant) as montant'))
            ->groupBy('mode')
            ->toBase()->get()->keyBy('mode');

        return collect(ModeReglement::cases())
            ->filter(fn (ModeReglement $m) => $mode === null || $m === $mode)
            ->map(fn (ModeReglement $m) => [
                'mode' => $m,
                'nombre' => (int) ($sommes[$m->value]->nombre ?? 0),
                'montant' => Money::ofMillimes((int) ($sommes[$m->value]->montant ?? 0)),
            ])
            ->values();
    }

    /**
     * @param  Collection<int, ParMode>  $parMode
     * @return array{nombre: int, montant: Money}
     */
    public function total(Collection $parMode): array
    {
        return [
            'nombre' => (int) $parMode->sum('nombre'),
            'montant' => Money::ofMillimes((int) $parMode->sum(fn (array $l) => $l['montant']->millimes)),
        ];
    }

    public function delaiCheque(): int
    {
        return max(1, (int) Centre::current()->cheque_retard_jours);
    }

    /**
     * Chèques et traites non encaissés. Filtre « retard » : chèque reçu depuis plus de N jours,
     * traite échue ; « a_venir » : les autres.
     *
     * @return Builder<Reglement>
     */
    public function aEncaisser(?ModeReglement $type = null, ?string $etat = null, string $recherche = '', ?CarbonInterface $today = null): Builder
    {
        $today = CarbonImmutable::instance($today ?? CarbonImmutable::today())->startOfDay();
        $limiteCheque = $today->subDays($this->delaiCheque())->toDateString();
        $retard = fn (Builder $q) => $q
            ->where(fn (Builder $c) => $c->where('mode', ModeReglement::Cheque->value)->whereDate('date', '<', $limiteCheque))
            ->orWhere(fn (Builder $t) => $t->where('mode', ModeReglement::Traite->value)
                ->whereRaw('coalesce(echeance, date) < ?', [$today->toDateString()]));
        $recherche = trim($recherche);

        return Reglement::query()
            ->aEncaisser()
            ->when($type !== null && $type->exigeNumero(), fn (Builder $q) => $q->where('mode', $type?->value))
            ->when($etat === 'retard', fn (Builder $q) => $q->where($retard))
            ->when($etat === 'a_venir', fn (Builder $q) => $q->whereNot($retard))
            ->when($recherche !== '', function (Builder $q) use ($recherche) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $recherche).'%';
                $q->where(fn (Builder $w) => $w->where('numero', 'like', $like)
                    ->orWhere('banque', 'like', $like)
                    ->orWhereHas('facture', fn (Builder $f) => $f->search($recherche)));
            })
            ->with(['facture:id,numero,client_id', 'facture.client:id,raison_sociale,compte_comptable'])
            ->orderByRaw('case when mode = ? then coalesce(echeance, date) else date end', [ModeReglement::Traite->value])
            ->orderBy('id');
    }

    /**
     * Indicateurs des effets à encaisser (tableau de bord et page dédiée).
     *
     * @return Indicateurs
     */
    public function indicateurs(?CarbonInterface $today = null): array
    {
        $tous = $this->aEncaisser(today: $today)->setEagerLoads([])->reorder()
            ->select('mode', DB::raw('count(*) as nombre'), DB::raw('sum(montant) as montant'))
            ->groupBy('mode')->toBase()->get()->keyBy('mode');
        $retard = $this->aEncaisser(etat: 'retard', today: $today)->setEagerLoads([])->reorder()
            ->selectRaw('count(*) as nombre, coalesce(sum(montant), 0) as montant')->toBase()->first();

        return [
            'nombre' => (int) $tous->sum('nombre'),
            'montant' => Money::ofMillimes((int) $tous->sum('montant')),
            'retard' => (int) ($retard->nombre ?? 0),
            'montant_retard' => Money::ofMillimes((int) ($retard->montant ?? 0)),
            'cheques' => (int) ($tous[ModeReglement::Cheque->value]->nombre ?? 0),
            'traites' => (int) ($tous[ModeReglement::Traite->value]->nombre ?? 0),
        ];
    }

    /**
     * Retenues à la source dont le certificat n'est pas encore reçu.
     *
     * @return array{nombre: int, montant: Money}
     */
    public function certificatsARecevoir(): array
    {
        $r = Reglement::query()->certificatsARecevoir()->toBase()
            ->selectRaw('count(*) as nombre, coalesce(sum(montant), 0) as montant')->first();

        return ['nombre' => (int) ($r->nombre ?? 0), 'montant' => Money::ofMillimes((int) ($r->montant ?? 0))];
    }

    /**
     * Marque un chèque ou une traite comme encaissé (rapproché) à la date donnée.
     */
    public function marquerEncaisse(Reglement $reglement, CarbonInterface $le): void
    {
        DB::transaction(function () use ($reglement, $le) {
            $reglement = Reglement::query()->whereKey($reglement->id)->lockForUpdate()->firstOrFail();
            if (! $reglement->estEffet()) {
                throw new \DomainException(__('tresorerie.errors.not_effect'));
            }
            if ($reglement->rapproche_le !== null) {
                throw new \DomainException(__('tresorerie.errors.already_cashed', ['date' => Fmt::date($reglement->rapproche_le)]));
            }
            if ($le->lessThan($reglement->date)) {
                throw new \DomainException(__('tresorerie.errors.before_receipt'));
            }
            $reglement->update(['rapproche_le' => $le->toDateString()]);
        });
    }
}
