<?php

namespace App\Exports\Feuilles;

use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * Feuille simple décrite par ses données : colonnes, lignes, totaux et notes.
 */
final class TableauFeuille extends Feuille
{
    /**
     * @param  list<array{0: string, 1: string}>  $colonnes
     * @param  list<list<string|int|float|Money|CarbonInterface|null>>  $lignes
     * @param  list<string|int|float|Money|CarbonInterface|null>|null  $totaux
     * @param  list<string>  $notes
     */
    public function __construct(
        private readonly string $titre,
        private readonly array $colonnes,
        private readonly array $lignes,
        private readonly ?array $totaux = null,
        private readonly array $notes = [],
    ) {}

    public function title(): string
    {
        return $this->titre;
    }

    protected function colonnes(): array
    {
        return $this->colonnes;
    }

    protected function lignes(): iterable
    {
        return $this->lignes;
    }

    protected function totaux(): ?array
    {
        return $this->totaux;
    }

    protected function notes(): array
    {
        return $this->notes;
    }
}
