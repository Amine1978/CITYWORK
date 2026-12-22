<?php

use App\Support\Money;
use App\Support\Totaux;

it('calcule TVA 19 %, TTC, timbre et net à payer', function () {
    $t = Totaux::calculer([Money::parse('90')]);

    expect($t->ht->millimes)->toBe(90_000)
        ->and($t->tva->millimes)->toBe(17_100)
        ->and($t->ttc()->millimes)->toBe(107_100)
        ->and($t->timbre->millimes)->toBe(1_000)
        ->and($t->net()->millimes)->toBe(108_100);
});

it('calcule la TVA sur le total HT et non ligne par ligne', function () {
    // 3 × 0,050 : TVA par ligne = 3 × 0,010 = 0,030 ; sur le total 0,150 × 19 % = 0,0285 → 0,029.
    $t = Totaux::calculer([Money::parse('0,05'), Money::parse('0,05'), Money::parse('0,05')]);

    expect($t->ht->millimes)->toBe(150)->and($t->tva->millimes)->toBe(29);
});

it('arrondit la TVA au millime demi-supérieur', function (string $ht, int $tva) {
    expect(Totaux::calculer([Money::parse($ht)])->tva->millimes)->toBe($tva);
})->with([
    'moitié exacte' => ['0,050', 10],      // 9,5 millimes → 10
    'sous la moitié' => ['1,234', 234],    // 234,46 → 234
    'au-dessus' => ['333,333', 63_333],    // 63 333,27 → 63 333
    'grand montant' => ['1500', 285_000],
]);

it('accepte un taux et un timbre explicites', function () {
    $t = Totaux::calculer([Money::parse('100')], 700, Money::zero());

    expect($t->tva->millimes)->toBe(7_000)->and($t->net()->millimes)->toBe(107_000)
        ->and($t->colonnes()['taux_tva'])->toBe(700);
});
