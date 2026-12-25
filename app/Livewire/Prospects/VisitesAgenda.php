<?php

namespace App\Livewire\Prospects;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Prospect;
use App\Models\ProspectActivite;
use App\Models\User;
use App\Models\Visite;
use App\Services\Prospects;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Agenda des visites (semaine) et tâches de relance à faire, par conseiller.
 *
 * @property-read Collection<int, User> $conseillers
 */
#[Title('Visites et relances')]
class VisitesAgenda extends Component
{
    use Toasts;

    /** Lundi de la semaine affichée (AAAA-MM-JJ). */
    #[Url(except: '')]
    public string $semaine = '';

    #[Url(except: '')]
    public string $conseiller = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Prospect::class);
        $this->semaine = $this->lundi()->toDateString();
    }

    public function decaler(int $semaines): void
    {
        $this->semaine = $this->lundi()->addWeeks(max(-52, min(52, $semaines)))->toDateString();
    }

    public function aujourdhui(): void
    {
        $this->semaine = CarbonImmutable::today()->startOfWeek()->toDateString();
    }

    public function basculerTache(int $id, Prospects $prospects): void
    {
        $this->authorize('viewAny', Prospect::class);
        $prospects->terminerTache(ProspectActivite::query()->where('type', 'tache')->findOrFail($id));
    }

    private function lundi(): CarbonImmutable
    {
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->semaine) ? CarbonImmutable::parse($this->semaine) : CarbonImmutable::today();

        return $d->startOfWeek();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function conseillers(): Collection
    {
        return User::query()->active()->permission(Permission::ProspectsGerer->value)->orderBy('name')->get(['id', 'name']);
    }

    public function render(): View
    {
        $lundi = $this->lundi();
        $tz = (string) config('app.timezone');
        $filtre = fn (Builder $q, string $col) => $q->when($this->conseiller !== '', fn (Builder $w) => $w->where($col, (int) $this->conseiller));

        $visites = Visite::query()
            ->when($this->conseiller !== '', fn (Builder $w) => $w->where('conseiller_id', (int) $this->conseiller))
            ->with(['prospect:id,nom,societe,telephone,etape', 'conseiller:id,name'])
            ->whereIn('statut', ['prevue', 'faite', 'absent'])
            ->whereBetween('debut', [$lundi->shiftTimezone('Africa/Tunis')->setTimezone($tz), $lundi->addDays(7)->shiftTimezone('Africa/Tunis')->setTimezone($tz)])
            ->orderBy('debut')->get()
            ->groupBy(fn (Visite $v) => $v->debut->setTimezone('Africa/Tunis')->toDateString());

        $taches = ProspectActivite::query()->where('type', 'tache')->whereNull('faite_le')
            ->where('echeance', '<=', CarbonImmutable::now()->addDays(7)->endOfDay())
            ->whereHas('prospect', fn (Builder $q) => $filtre($q->whereIn('etape', Prospect::OUVERTES), 'conseiller_id'))
            ->with('prospect:id,nom,societe,conseiller_id')
            ->orderBy('echeance')->limit(100)->get();

        return view('livewire.prospects.visites-agenda', [
            'jours' => collect(range(0, 5))->map(fn (int $i) => $lundi->addDays($i)),
            'dimanche' => $lundi->addDays(6),
            'visites' => $visites,
            'taches' => $taches,
            'lundi' => $lundi,
        ]);
    }
}
