<?php

namespace App\Services\ElFatoora;

use App\Support\Money;
use NumberFormatter;

/**
 * Montant en toutes lettres, en majuscules : « DEUX DINARS ET CINQ CENT QUARANTE MILLIMES ».
 */
final class MontantEnLettres
{
    public static function tnd(Money $montant): string
    {
        $f = new NumberFormatter('fr', NumberFormatter::SPELLOUT);
        $abs = abs($montant->millimes);
        $dinars = intdiv($abs, 1000);
        $millimes = $abs % 1000;

        $texte = $f->format($dinars).' '.($dinars > 1 ? 'dinars' : 'dinar');
        if ($millimes > 0) {
            $texte .= ' et '.$f->format($millimes).' '.($millimes > 1 ? 'millimes' : 'millime');
        }

        return mb_strtoupper(($montant->millimes < 0 ? 'moins ' : '').str_replace('-', ' ', $texte));
    }
}
