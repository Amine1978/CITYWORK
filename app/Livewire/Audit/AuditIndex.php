<?php

namespace App\Livewire\Audit;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

/**
 * Journal d'audit (admin) : qui a fait quoi, quand, avec le détail des changements.
 *
 * @property-read Activity|null $detail
 */
#[Title('Journal d’audit')]
class AuditIndex extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $journal = '';

    #[Url(except: '')]
    public string $auteur = '';

    #[Url(except: '')]
    public string $du = '';

    #[Url(except: '')]
    public string $au = '';

    public ?int $detailId = null;

    public bool $showDetail = false;

    public function mount(): void
    {
        $this->authorize(Permission::AuditVoir->value);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'journal', 'auteur', 'du', 'au'], true)) {
            $this->resetPage();
        }
    }

    public function reinitialiser(): void
    {
        $this->reset('search', 'journal', 'auteur', 'du', 'au');
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Activity>
     */
    #[Computed]
    public function activites(): LengthAwarePaginator
    {
        $date = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
        $search = trim($this->search);

        return Activity::query()
            ->with(['causer', 'subject'])
            ->when($this->journal !== '', fn (Builder $q) => $q->where('log_name', $this->journal))
            ->when($this->auteur === 'systeme', fn (Builder $q) => $q->whereNull('causer_id'))
            ->when(ctype_digit($this->auteur), fn (Builder $q) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', (int) $this->auteur))
            ->when($date($this->du), fn (Builder $q, string $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($date($this->au), fn (Builder $q, string $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('description', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%')
                ->orWhere('subject_type', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%')))
            ->latest('id')
            ->paginate(30);
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed(persist: true)]
    public function journaux(): Collection
    {
        return Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed(persist: true)]
    public function auteurs(): Collection
    {
        return User::query()->whereIn('id', Activity::query()->whereNotNull('causer_id')->distinct()->select('causer_id'))
            ->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function detail(): ?Activity
    {
        return $this->detailId ? Activity::query()->with(['causer', 'subject'])->find($this->detailId) : null;
    }

    public function voir(int $id): void
    {
        $this->detailId = $id;
        unset($this->detail);
        $this->showDetail = true;
    }

    /**
     * Changements lisibles d'une activité : [champ, ancienne valeur, nouvelle valeur].
     *
     * @return list<array{0: string, 1: string|null, 2: string|null}>
     */
    public static function changements(Activity $a): array
    {
        $props = $a->properties;
        $nouveaux = (array) ($props['attributes'] ?? []);
        $anciens = (array) ($props['old'] ?? []);
        $lignes = [];
        foreach (array_unique([...array_keys($nouveaux), ...array_keys($anciens)]) as $champ) {
            $lignes[] = [(string) $champ, self::valeur($anciens[$champ] ?? null), self::valeur($nouveaux[$champ] ?? null)];
        }
        if ($lignes === []) {
            foreach ($props->except(['attributes', 'old'])->all() as $cle => $valeur) {
                $lignes[] = [(string) $cle, null, self::valeur($valeur)];
            }
        }

        return $lignes;
    }

    /**
     * Description lisible : les événements Eloquent par défaut (created, updated, deleted)
     * sont traduits ; les descriptions métier sont déjà en français.
     */
    public static function libelle(Activity $a): string
    {
        $description = (string) $a->description;

        return in_array($description, ['created', 'updated', 'deleted'], true)
            ? __('audit.descriptions.'.$description)
            : $description;
    }

    private static function valeur(mixed $v): ?string
    {
        return match (true) {
            $v === null => null,
            is_bool($v) => $v ? __('ui.yes') : __('ui.no'),
            is_scalar($v) => (string) $v,
            default => (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    public function render(): View
    {
        return view('livewire.audit.audit-index');
    }
}
