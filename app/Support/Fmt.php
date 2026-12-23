<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Formats d'affichage tunisiens (dates jj/mm/aaaa, montants 1 234,567 TND).
 */
final class Fmt
{
    public static function date(CarbonInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return ($date instanceof CarbonInterface ? $date : Carbon::parse($date))->format('d/m/Y');
    }

    public static function dateTime(CarbonInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return ($date instanceof CarbonInterface ? $date : Carbon::parse($date))
            ->timezone(config('app.timezone'))
            ->format('d/m/Y à H:i');
    }

    public static function money(Money|int|null $amount, bool $withCurrency = true): string
    {
        if ($amount === null) {
            return '';
        }

        return ($amount instanceof Money ? $amount : Money::ofMillimes($amount))->format($withCurrency);
    }

    /**
     * « 2027-03 » → « Mars 2027 ».
     */
    public static function mois(string $mois): string
    {
        $date = Carbon::createFromFormat('!Y-m', $mois);

        return $date ? ucfirst($date->translatedFormat('F Y')) : $mois;
    }
}
