<?php

use App\Support\Money;

it('lit les saisies en dinars sans passer par un flottant', function (string $input, int $millimes) {
    expect(Money::parse($input)->millimes)->toBe($millimes);
})->with([
    ['90', 90_000],
    ['90,5', 90_500],
    ['1 234,567', 1_234_567],
    ["1\u{202F}234.5", 1_234_500],
    ['0,001', 1],
    ['-12,3', -12_300],
    ['250 TND', 250_000],
]);

it('refuse plus de trois décimales ou un texte invalide', function (string $input) {
    Money::parse($input);
})->with(['1,2345', 'abc', '', '1,2,3'])->throws(InvalidArgumentException::class);

it('formate au format tunisien', function () {
    expect(Money::ofMillimes(1_234_567)->format())->toBe("1\u{202F}234,567\u{00A0}TND")
        ->and(Money::ofMillimes(90_000)->format(false))->toBe('90,000')
        ->and(Money::ofMillimes(-500)->format(false))->toBe('−0,500')
        ->and(Money::ofMillimes(1_234_567)->toDecimal())->toBe('1234.567');
});

it('arrondit au millime demi-supérieur', function () {
    // 0,005 × 19 % = 0,00095 TND = 0,95 millime -> 1 millime
    expect(Money::ofMillimes(5)->percent(1900)->millimes)->toBe(1)
        // 2,5 millimes -> 3
        ->and(Money::roundHalfUp(5, 2))->toBe(3)
        ->and(Money::roundHalfUp(-5, 2))->toBe(-3)
        // 2,4 -> 2
        ->and(Money::roundHalfUp(12, 5))->toBe(2);
});

it('calcule la TVA à 19 % au millime', function () {
    // 90,000 HT -> TVA 17,100
    expect(Money::parse('90')->percent(1900)->millimes)->toBe(17_100)
        // 333,333 HT -> 63,33327 -> 63,333
        ->and(Money::parse('333,333')->percent(1900)->millimes)->toBe(63_333)
        // 0,050 HT -> 0,0095 -> 0,010 (demi-supérieur au-delà de 0,5 millime)
        ->and(Money::parse('0,05')->percent(1900)->millimes)->toBe(10);
});

it('applique une majoration en pourcentage', function () {
    // 250 + 5 % = 262,500 ; puis + 5 % = 275,625 (cumulatif)
    $an2 = Money::parse('250')->increaseBy(500);
    expect($an2->millimes)->toBe(262_500)
        ->and($an2->increaseBy(500)->millimes)->toBe(275_625);
});

it('additionne et compare les montants', function () {
    $a = Money::parse('10,5');
    $b = Money::parse('0,5');

    expect($a->plus($b)->millimes)->toBe(11_000)
        ->and($a->minus($b)->millimes)->toBe(10_000)
        ->and($a->times(3)->millimes)->toBe(31_500)
        ->and($a->greaterThan($b))->toBeTrue()
        ->and(Money::zero()->isZero())->toBeTrue();
});
