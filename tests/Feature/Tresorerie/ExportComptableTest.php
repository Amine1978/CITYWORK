<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Exports\EcrituresExport;
use App\Livewire\Comptabilite\ExportComptable;
use App\Models\Centre;
use App\Models\Client;
use App\Services\Comptabilite\Ecritures;
use App\Services\Tresorerie;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->facture = factureAbonnement(950_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'compte_comptable' => '411001'])->id]);
    $regler = app(EnregistrerReglement::class);
    $this->especes = $regler->handle($this->facture, ['date' => CarbonImmutable::parse('2027-03-11'), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('100')]);
    $this->cheque = $regler->handle($this->facture, ['date' => CarbonImmutable::parse('2027-03-12'), 'mode' => ModeReglement::Cheque, 'montant' => Money::parse('500'), 'numero' => '0042', 'banque' => 'BIAT']);
    $this->virement = $regler->handle($this->facture, ['date' => CarbonImmutable::parse('2027-03-13'), 'mode' => ModeReglement::Virement, 'montant' => Money::parse('31,500')]);
    app(Tresorerie::class)->marquerEncaisse($this->cheque, CarbonImmutable::parse('2027-03-20'));
    $this->du = CarbonImmutable::parse('2027-03-01');
    $this->au = CarbonImmutable::parse('2027-03-31');
});

/** @return array<string, array{0: int, 1: int}> débit et crédit par compte d'une pièce */
function mouvements(Collection $ecritures, string $piece): array
{
    return $ecritures->where('piece', $piece)->mapWithKeys(fn ($e) => [$e['journal'].':'.$e['compte'] => [$e['debit'], $e['credit']]])->all();
}

it('passe la facture au journal des ventes : client, prestations, TVA et timbre', function () {
    $e = app(Ecritures::class)->periode($this->du, $this->au);

    // 950,000 HT ; TVA 180,500 ; timbre 1,000 ; net 1 131,500.
    expect(mouvements($e, $this->facture->numero))->toBe([
        'VT:411001' => [1_131_500, 0],
        'VT:706' => [0, 950_000],
        'VT:4366' => [0, 180_500],
        'VT:4371' => [0, 1_000],
    ]);
});

it('passe chaque règlement selon son mode, et l’encaissement du chèque en banque', function () {
    $e = app(Ecritures::class)->periode($this->du, $this->au);
    $piece = fn ($r) => 'RG-'.str_pad((string) $r->id, 6, '0', STR_PAD_LEFT);

    expect(mouvements($e->where('date', CarbonImmutable::parse('2027-03-11')), $piece($this->especes)))->toBe(['CA:54' => [100_000, 0], 'CA:411001' => [0, 100_000]])
        ->and(mouvements($e->where('date', CarbonImmutable::parse('2027-03-12')), $piece($this->cheque)))->toBe(['BQ:5111' => [500_000, 0], 'BQ:411001' => [0, 500_000]])
        ->and(mouvements($e->where('date', CarbonImmutable::parse('2027-03-20')), $piece($this->cheque)))->toBe(['BQ:532' => [500_000, 0], 'BQ:5111' => [0, 500_000]])
        ->and(mouvements($e, $piece($this->virement)))->toBe(['BQ:532' => [31_500, 0], 'BQ:411001' => [0, 31_500]])
        ->and($e->firstWhere('compte', '5111')['libelle'])->toContain('Chèque n° 0042 BIAT');
});

it('équilibre chaque pièce et la balance, et reflète le reste dû sur le compte client', function () {
    $s = app(Ecritures::class);
    $e = $s->periode($this->du, $this->au);
    $balance = $s->balance($e);

    expect($s->desequilibres($e))->toBe([])
        ->and($e->sum('debit'))->toBe($e->sum('credit'))
        ->and($balance['411001']['solde'])->toBe($this->facture->fresh()->reste()->millimes) // 1 131,500 − 631,500 = 500,000
        ->and($balance['411001']['solde'])->toBe(500_000)
        ->and($balance['5111']['solde'])->toBe(0)
        ->and($balance['532']['solde'])->toBe(531_500);
});

it('contre-passe un avoir et ignore ce qui sort de la période', function () {
    $this->travelTo(CarbonImmutable::parse('2027-04-02 09:00'));
    $avoir = app(EmettreAvoir::class)->handle(factureAbonnement(100_000), 'Erreur de formule');
    $s = app(Ecritures::class);
    $avril = $s->periode(CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-04-30'));
    $lignes = $avril->where('piece', $avoir->numero);

    expect($s->periode($this->du, $this->au)->pluck('piece'))->not->toContain($avoir->numero)
        ->and($lignes->firstWhere('compte', '706')['debit'])->toBe(100_000)
        ->and($lignes->firstWhere('compte', '4366')['debit'])->toBe(19_000)
        ->and($lignes->sum('debit'))->toBe($lignes->sum('credit'))
        ->and($s->desequilibres($avril))->toBe([]);
});

it('suit les comptes et journaux réglés et peut se passer des comptes d’attente', function () {
    Centre::current()->update(['comptabilite' => ['comptes' => ['ventes' => '706100', 'banque' => '5321'], 'journaux' => ['banque' => 'BIA'], 'comptes_attente' => false]]);
    $e = app(Ecritures::class)->periode($this->du, $this->au);
    $piece = 'RG-'.str_pad((string) $this->cheque->id, 6, '0', STR_PAD_LEFT);

    expect($e->pluck('compte'))->toContain('706100')->not->toContain('5111')
        ->and(mouvements($e, $piece))->toBe(['BIA:5321' => [500_000, 0], 'BIA:411001' => [0, 500_000]])
        ->and($e->firstWhere('compte', '4366'))->not->toBeNull(); // valeurs par défaut conservées
});

it('exporte en Excel (Écritures et Balance) et en CSV', function () {
    $export = new EcrituresExport($this->du, $this->au);
    $chemin = tempnam(sys_get_temp_dir(), 'cw-cpt-').'.xlsx';
    file_put_contents($chemin, Excel::raw($export, ExcelFormat::XLSX));
    $classeur = IOFactory::load($chemin);
    $feuille = $classeur->getSheetByName('Écritures');
    $n = app(Ecritures::class)->periode($this->du, $this->au)->count();

    expect($classeur->getSheetNames())->toBe(['Écritures', 'Balance'])
        ->and($feuille->getCell('A1')->getValue())->toBe('Journal')
        ->and($feuille->getCell('D2')->getValue())->toBe('411001')
        ->and((float) $feuille->getCell('F2')->getValue())->toBe(1131.5)
        ->and($feuille->getCell('A'.($n + 2))->getValue())->toBe('Total')
        ->and($feuille->getCell('F'.($n + 2))->getValue())->toEqual($feuille->getCell('G'.($n + 2))->getValue());

    $csv = $export->csv();
    $lignes = explode("\n", trim($csv));
    expect($csv)->toStartWith("\u{FEFF}Journal;Date;Pièce;Compte")
        ->and($lignes)->toHaveCount($n + 1)
        ->and($lignes[1])->toStartWith('VT;10/03/2027;FA-2027-')->toContain(';411001;')->toContain(';1131,500;');
});

it('affiche la page, filtre par journal, télécharge et enregistre les réglages', function () {
    Livewire::test(ExportComptable::class)->set('du', '2027-03-01')->set('au', '2027-03-31')
        ->assertOk()->assertSee('Équilibré')->assertSee('Facture '.$this->facture->numero)
        ->set('journal', 'CA')->assertDontSee('Facture '.$this->facture->numero)->assertSee('Règlement Espèces')
        ->call('telecharger', 'xlsx')->assertFileDownloaded('ecritures-2027-03-01-au-2027-03-31.xlsx')
        ->call('telecharger', 'csv')->assertFileDownloaded('ecritures-2027-03-01-au-2027-03-31.csv')
        ->set('comptes.ventes', '70610')->set('journaux.ventes', 've')->call('enregistrerReglages')->assertHasNoErrors()
        ->set('comptes.tva', 'x y')->call('enregistrerReglages')->assertHasErrors('comptes.tva');

    expect(Centre::current()->fresh()->comptabilite['comptes']['ventes'])->toBe('70610')
        ->and(Centre::current()->fresh()->comptabilite['journaux']['ventes'])->toBe('VE');

    Livewire::test(ExportComptable::class)->call('reglagesStandard');
    expect(Centre::current()->fresh()->comptabilite)->toBeNull();
});

it('ouvre l’export au comptable (sans réglages) et le ferme à l’accueil', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('comptabilite.export'))->assertOk();
    Livewire::test(ExportComptable::class)->call('enregistrerReglages')->assertForbidden();

    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('comptabilite.export'))->assertForbidden();
});
