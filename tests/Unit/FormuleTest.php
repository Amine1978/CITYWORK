<?php

use App\Enums\Periode;
use App\Models\Formule;
use App\Support\Percent;

function formule(string $prix, Periode $periode, int $majoration = 0): Formule
{
    return new Formule(['nom' => 'Test', 'prix' => $prix, 'periode' => $periode, 'majoration' => $majoration]);
}

it('calcule l’équivalent mensuel = prix × périodes par an ÷ 12, au millime', function (string $prix, Periode $periode, int $attendu) {
    expect(formule($prix, $periode)->equivalentMensuel()->millimes)->toBe($attendu);
})->with([
    'mois' => ['90', Periode::Mois, 90_000],
    'année' => ['1200', Periode::Annee, 100_000],
    'semestre' => ['600', Periode::Semestre, 100_000],
    'trimestre' => ['1000', Periode::Trimestre, 333_333],
    'semaine' => ['25', Periode::Semaine, 108_333],
    'jour (demi-supérieur)' => ['100', Periode::Jour, 3_041_667],
    'jour, prix au millime' => ['120,5', Periode::Jour, 3_665_208],
]);

it('affiche le prix dans une autre unité à partir de l’équivalent mensuel', function () {
    $f = formule('1200', Periode::Annee);

    expect($f->prixPar(Periode::Annee)->millimes)->toBe(1_200_000)
        ->and($f->prixPar(Periode::Mois)->millimes)->toBe(100_000)
        ->and($f->prixPar(Periode::Trimestre)->millimes)->toBe(300_000)
        ->and($f->prixPar(Periode::Jour)->millimes)->toBe(3_288); // 100 × 12 ÷ 365 = 3,2876…
});

it('lit et affiche les pourcentages en centièmes', function () {
    expect(Percent::parse('5'))->toBe(500)
        ->and(Percent::parse('2,5'))->toBe(250)
        ->and(Percent::parse('2.75 %'))->toBe(275)
        ->and(Percent::tryParse('2,555'))->toBeNull()
        ->and(Percent::tryParse('-1'))->toBeNull()
        ->and(Percent::format(250))->toBe("2,5\u{00A0}%")
        ->and(Percent::toInput(500))->toBe('5');
});
