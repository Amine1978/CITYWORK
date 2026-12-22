<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Montant saisi en TND (3 décimales au plus), borné en millimes.
 */
class MoneyAmount implements ValidationRule
{
    public function __construct(
        private readonly int $minMillimes = 0,
        private readonly int $maxMillimes = 1_000_000_000,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $money = is_scalar($value) ? Money::tryParse((string) $value) : null;

        if ($money === null) {
            $fail('validation.money')->translate();

            return;
        }
        if ($money->millimes < $this->minMillimes) {
            $fail('validation.money_min')->translate(['min' => Money::ofMillimes($this->minMillimes)->format()]);

            return;
        }
        if ($money->millimes > $this->maxMillimes) {
            $fail('validation.money_max')->translate(['max' => Money::ofMillimes($this->maxMillimes)->format()]);
        }
    }
}
