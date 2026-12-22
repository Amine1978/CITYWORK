<?php

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Montant en dinars tunisiens stocké en millimes (entier).
 *
 * 1 TND = 1 000 millimes. Aucun calcul ne passe par un nombre flottant.
 */
final class Money implements JsonSerializable, Stringable
{
    public const CURRENCY = 'TND';

    private function __construct(public readonly int $millimes) {}

    public static function ofMillimes(int $millimes): self
    {
        return new self($millimes);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Lit une saisie utilisateur : « 1234,5 », « 1 234.567 », « 90 », « -12,3 ».
     * Plus de 3 décimales est refusé (pas d'arrondi silencieux).
     */
    public static function parse(string|int $value): self
    {
        if (is_int($value)) {
            return new self($value * 1000);
        }

        $clean = str_replace(["\u{00A0}", "\u{202F}", ' ', self::CURRENCY], '', trim($value));
        $clean = str_replace(',', '.', $clean);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,3}))?$/', $clean, $m)) {
            throw new InvalidArgumentException("Montant invalide : « {$value} ».");
        }

        $millimes = ((int) $m[2]) * 1000 + (int) str_pad($m[3] ?? '', 3, '0');

        return new self($m[1] === '-' ? -$millimes : $millimes);
    }

    public static function tryParse(?string $value): ?self
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return self::parse($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function plus(self $other): self
    {
        return new self($this->millimes + $other->millimes);
    }

    public function minus(self $other): self
    {
        return new self($this->millimes - $other->millimes);
    }

    public function times(int $quantity): self
    {
        return new self($this->millimes * $quantity);
    }

    /**
     * Multiplie par une fraction entière num/den, arrondi au millime demi-supérieur
     * (les moitiés s'éloignent de zéro).
     */
    public function multiplyFraction(int $numerator, int $denominator): self
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('Le dénominateur doit être positif.');
        }

        return new self(self::roundHalfUp($this->millimes * $numerator, $denominator));
    }

    /**
     * Applique un pourcentage exprimé en centièmes de pour cent (1900 = 19 %).
     */
    public function percent(int $basisPoints): self
    {
        return $this->multiplyFraction($basisPoints, 10000);
    }

    /**
     * Majoration : montant × (1 + pourcentage).
     */
    public function increaseBy(int $basisPoints): self
    {
        return $this->multiplyFraction(10000 + $basisPoints, 10000);
    }

    public function isZero(): bool
    {
        return $this->millimes === 0;
    }

    public function isPositive(): bool
    {
        return $this->millimes > 0;
    }

    public function isNegative(): bool
    {
        return $this->millimes < 0;
    }

    public function equals(self $other): bool
    {
        return $this->millimes === $other->millimes;
    }

    public function greaterThan(self $other): bool
    {
        return $this->millimes > $other->millimes;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->millimes <= $other->millimes;
    }

    public static function max(self $a, self $b): self
    {
        return $a->millimes >= $b->millimes ? $a : $b;
    }

    /**
     * Valeur décimale exacte sous forme de chaîne : « 1234.567 ».
     */
    public function toDecimal(): string
    {
        $abs = abs($this->millimes);

        return ($this->millimes < 0 ? '-' : '').intdiv($abs, 1000).'.'.str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Valeur pour un champ de formulaire : « 1234,567 ».
     */
    public function toInput(): string
    {
        return str_replace('.', ',', $this->toDecimal());
    }

    /**
     * Format d'affichage tunisien : « 1 234,567 TND » (espace fine insécable pour les milliers).
     */
    public function format(bool $withCurrency = true): string
    {
        $abs = abs($this->millimes);
        $units = number_format(intdiv($abs, 1000), 0, ',', "\u{202F}");
        $text = ($this->millimes < 0 ? '−' : '').$units.','.str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);

        return $withCurrency ? $text."\u{00A0}".self::CURRENCY : $text;
    }

    public function __toString(): string
    {
        return $this->format();
    }

    public function jsonSerialize(): int
    {
        return $this->millimes;
    }

    /**
     * Division entière arrondie demi-supérieur (loin de zéro), sans flottant.
     */
    public static function roundHalfUp(int $numerator, int $denominator): int
    {
        $sign = (($numerator < 0) !== ($denominator < 0)) ? -1 : 1;
        $n = abs($numerator);
        $d = abs($denominator);
        $q = intdiv($n, $d);

        if (($n % $d) * 2 >= $d) {
            $q++;
        }

        return $sign * $q;
    }
}
