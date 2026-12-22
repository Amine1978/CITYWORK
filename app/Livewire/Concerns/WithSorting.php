<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Url;

/**
 * Tri des tableaux : la colonne doit figurer dans $sortable.
 * À utiliser avec Livewire\WithPagination (retour en page 1 à chaque tri).
 */
trait WithSorting
{
    #[Url(as: 'tri', except: '')]
    public string $sortField = '';

    #[Url(as: 'sens', except: 'asc')]
    public string $sortDirection = 'asc';

    public function sortBy(string $field): void
    {
        if (! in_array($field, $this->sortable, true)) {
            return;
        }

        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;

        $this->resetPage();
    }

    /**
     * Colonne de tri sûre (liste blanche), même si l'URL a été modifiée à la main.
     */
    protected function sortColumn(): string
    {
        return in_array($this->sortField, $this->sortable, true) ? $this->sortField : $this->sortable[0];
    }

    protected function sortDir(): string
    {
        return $this->sortDirection === 'desc' ? 'desc' : 'asc';
    }

    public function updatedSortField(): void
    {
        if (! in_array($this->sortField, $this->sortable, true)) {
            $this->sortField = $this->sortable[0];
        }
    }

    public function updatedSortDirection(): void
    {
        if (! in_array($this->sortDirection, ['asc', 'desc'], true)) {
            $this->sortDirection = 'asc';
        }
    }
}
