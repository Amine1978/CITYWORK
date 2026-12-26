<?php

namespace App\Livewire\Concerns;

use App\Support\Tej;
use Illuminate\Validation\Rule;

/**
 * Case « Retenue à la source » : nature de l'opération (code TEJ) et taux, proposé d'après la nature.
 */
trait SaisitRetenue
{
    public bool $retenir = false;

    public string $rs_code = '';

    /** « base:taux », ex. « ttc:1000 ». */
    public string $retenue = '';

    public function updatedRsCode(): void
    {
        $t = Tej::taux($this->rs_code);
        if ($t !== null) {
            $this->retenue = $t['base'].':'.$t['taux'];
        }
        $this->retenueChangee();
    }

    public function updatedRetenir(): void
    {
        $this->retenueChangee();
    }

    public function updatedRetenue(): void
    {
        $this->retenueChangee();
    }

    /** À compléter par le formulaire dont un montant dépend de la retenue. */
    protected function retenueChangee(): void {}

    protected function remplirRetenue(?int $taux, ?string $base, ?string $code): void
    {
        $this->retenir = $taux !== null;
        $this->rs_code = (string) $code;
        $this->retenue = $taux !== null ? $base.':'.$taux : '';
    }

    /**
     * @return array{base: string, taux: int}|null
     */
    protected function choixRetenue(): ?array
    {
        return $this->retenir && preg_match('/^(ttc|tva):(\d{1,5})$/', $this->retenue, $m) === 1 && array_key_exists($this->retenue, $this->tauxRetenue())
            ? ['base' => $m[1], 'taux' => (int) $m[2]] : null;
    }

    /**
     * @return array{rs_taux: int|null, rs_base: string|null, rs_code: string|null}
     */
    protected function donneesRetenue(): array
    {
        $choix = $this->choixRetenue();

        return ['rs_taux' => $choix['taux'] ?? null, 'rs_base' => $choix['base'] ?? null, 'rs_code' => $choix !== null ? ($this->rs_code ?: null) : null];
    }

    /**
     * @return array<string, string>
     */
    protected function tauxRetenue(): array
    {
        return Tej::options();
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function reglesRetenue(): array
    {
        return [
            'rs_code' => $this->retenir ? ['required', fn (string $a, mixed $v, callable $echec) => Tej::connu((string) $v) ?: $echec(__('validation.in'))] : ['nullable'],
            'retenue' => $this->retenir ? ['required', Rule::in(array_keys($this->tauxRetenue()))] : ['nullable'],
        ];
    }
}
