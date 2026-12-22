<?php

namespace App\Casts;

use App\Support\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Colonne entière en millimes <-> objet Money.
 *
 * @implements CastsAttributes<Money|null, mixed>
 */
class MoneyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        return $value === null ? null : Money::ofMillimes((int) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        return match (true) {
            $value === null => null,
            $value instanceof Money => $value->millimes,
            is_int($value) => $value,
            is_string($value) => Money::parse($value)->millimes,
            default => throw new InvalidArgumentException("Le champ {$key} attend un montant Money, un entier en millimes ou une chaîne décimale ; les nombres flottants sont refusés."),
        };
    }
}
