<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Exports\EtatFacturationExport;
use App\Livewire\Factures\FactureIndex;
use App\Models\Client;
use App\Services\EtatFacturation;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

beforeEach(function () {
    $this->actingAs(userWithRole(Role::Admin));

    // Février : deux factures, dont une réglée en partie par chèque puis espèces.
    $this->travelTo(now()->setDate(2027, 2, 5)->setTime(9, 0));
    $this->a = factureAbonnement(90_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'compte_comptable' => '411001'])->id]);
    $this->b = factureAbonnement(950_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Djerba Tech', 'compte_comptable' => '411006'])->id]);
    $reglement = app(EnregistrerReglement::class);
    $reglement->handle($this->a, ['date' => CarbonImmutable::parse('2027-02-06'), 'mode' => ModeReglement::Cheque, 'montant' => Money::ofMillimes(50_000), 'numero' => '123']);
    $reglement->handle($this->a, ['date' => CarbonImmutable::parse('2027-02-08'), 'mode' => ModeReglement::Especes, 'montant' => Money::ofMillimes(8_100)]);

    // Mars : une facture annulée par avoir et une facture payée.
    $this->travelTo(now()->setDate(2027, 3, 3)->setTime(9, 0));
    $this->c = factureAbonnement(100_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Sahel Import', 'compte_comptable' => '411004'])->id]);
    $this->avoir = app(EmettreAvoir::class)->handle($this->c, 'Erreur');
    $this->d = factureAbonnement(250_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Nova Digital', 'compte_comptable' => '411003'])->id]);
    $reglement->handle($this->d, ['date' => CarbonImmutable::parse('2027-03-04'), 'mode' => ModeReglement::Virement, 'montant' => $this->d->net]);

    $this->travelTo(now()->setDate(2027, 3, 25)->setTime(9, 0));
    $this->etat = app(EtatFacturation::class);
});

it('liste les factures de la période avec réglé, reste, modes et dernier règlement', function () {
    $lignes = $this->etat->lignes(CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2027-03-31'));

    expect($lignes->pluck('numero')->all())->toBe([$this->a->numero, $this->b->numero, $this->c->numero, $this->d->numero]);

    $a = $lignes->firstWhere('numero', $this->a->numero);
    expect($a['client'])->toBe('Atlas Conseil')
        ->and($a['compte'])->toBe('411001')
        ->and($a['periode'])->toBe('2027-02')
        ->and($a['net']->millimes)->toBe(108_100)
        ->and($a['regle']->millimes)->toBe(58_100)
        ->and($a['reste']->millimes)->toBe(50_000)
        ->and($a['modes'])->toBe('Chèque, Espèces')
        ->and($a['dernier_reglement']->toDateString())->toBe('2027-02-08')
        ->and($a['statut'])->toBe('Partiel – en retard');

    expect($lignes->firstWhere('numero', $this->c->numero)['statut'])->toBe('Annulée ('.$this->avoir->numero.')');
});

it('exclut les factures annulées des totaux et de la synthèse mensuelle', function () {
    $lignes = $this->etat->lignes(CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2027-03-31'));
    $totaux = $this->etat->totaux($lignes);

    expect($totaux['nombre'])->toBe(3)
        ->and($totaux['ht']->millimes)->toBe(90_000 + 950_000 + 250_000)
        ->and($totaux['net']->millimes)->toBe(108_100 + 1_131_500 + 298_500)
        ->and($totaux['regle']->millimes)->toBe(58_100 + 298_500)
        ->and($totaux['reste']->millimes)->toBe(50_000 + 1_131_500);

    $synthese = $this->etat->synthese($lignes);
    expect($synthese->pluck('libelle')->all())->toBe(['Février 2027', 'Mars 2027'])
        ->and($synthese[0]['nombre'])->toBe(2)
        ->and($synthese[0]['encaisse']->millimes)->toBe(58_100)
        ->and($synthese[1]['nombre'])->toBe(1)
        ->and($synthese[1]['net']->millimes)->toBe(298_500)
        ->and($synthese[1]['reste']->millimes)->toBe(0);
});

it('ne retient que les factures datées dans la période', function () {
    $lignes = $this->etat->lignes(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'));

    expect($lignes->pluck('numero')->all())->toBe([$this->c->numero, $this->d->numero]);
});

function classeur(EtatFacturationExport $export): Spreadsheet
{
    $chemin = tempnam(sys_get_temp_dir(), 'cw-xlsx-').'.xlsx';
    file_put_contents($chemin, Excel::raw($export, ExcelFormat::XLSX));

    return IOFactory::load($chemin);
}

it('écrit les feuilles Factures et Synthèse mensuelle avec des montants numériques', function () {
    $book = classeur(new EtatFacturationExport(CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2027-03-31')));

    expect($book->getSheetNames())->toBe(['Factures', 'Synthèse mensuelle']);

    $f = $book->getSheetByName('Factures');
    expect($f->rangeToArray('A1:O1')[0])->toBe(['N° facture', 'Date', 'Client', 'Compte', 'Période', 'Total HT', 'TVA', 'Total TTC', 'Timbre', 'Net à payer', 'Statut', 'Montant réglé', 'Reste à payer', 'Modes de règlement', 'Dernier règlement']);
    expect($f->getCell('A2')->getValue())->toBe($this->a->numero)
        ->and($f->getCell('B2')->getFormattedValue())->toBe('05/02/2027')
        ->and($f->getCell('D2')->getValue())->toBe('411001')
        ->and($f->getCell('J2')->getValue())->toEqual(108.1)
        ->and($f->getStyle('J2')->getNumberFormat()->getFormatCode())->toBe('#,##0.000')
        ->and($f->getCell('M2')->getValue())->toEqual(50)
        ->and($f->getCell('O2')->getFormattedValue())->toBe('08/02/2027');

    // Ligne de totaux après les 4 factures, puis la mention des factures annulées.
    expect($f->getCell('A6')->getValue())->toBe('Total')
        ->and($f->getCell('C6')->getValue())->toBe('3 factures')
        ->and($f->getCell('J6')->getValue())->toEqual(1538.1)
        ->and($f->getStyle('A6')->getFont()->getBold())->toBeTrue()
        ->and($f->getCell('A8')->getValue())->toContain('1 facture annulée par avoir')
        ->and($f->getAutoFilter()->getRange())->toBe('A1:O5')
        ->and($f->getFreezePane())->toBe('A2');

    $s = $book->getSheetByName('Synthèse mensuelle');
    expect($s->rangeToArray('A1:G1')[0])->toBe(['Mois', 'Nombre de factures', 'Total HT', 'TVA', 'Net à payer', 'Encaissé', 'Reste à payer'])
        ->and($s->rangeToArray('A2:B3', null, false, false))->toBe([['Février 2027', 2], ['Mars 2027', 1]])
        ->and($s->getCell('A4')->getValue())->toBe('Total')
        ->and($s->getCell('G4')->getValue())->toEqual(1181.5);
});

it('exporte depuis la liste des factures, sur la période filtrée', function () {
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(FactureIndex::class)
        ->set('du', '2027-02-01')->set('au', '2027-02-28')
        ->call('openExport')
        ->assertSet('exportDu', '2027-02-01')->assertSet('exportAu', '2027-02-28')
        ->call('export')
        ->assertFileDownloaded('etat-facturation-2027-02-01-au-2027-02-28.xlsx');
});

it('propose le mois en cours par défaut et valide la période', function () {
    Livewire::test(FactureIndex::class)
        ->call('openExport')
        ->assertSet('exportDu', '2027-03-01')->assertSet('exportAu', '2027-03-31')
        ->set('exportAu', '2027-02-01')
        ->call('export')
        ->assertHasErrors(['exportAu'])
        ->assertNoFileDownloaded()
        ->set('exportDu', '2020-01-01')->set('exportAu', '2027-01-01')
        ->call('export')
        ->assertHasErrors(['exportAu']);
});
