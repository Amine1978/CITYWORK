<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Enums\Role;
use App\Exports\EffetsExport;
use App\Exports\JournalCaisseExport;
use App\Livewire\Dashboard;
use App\Livewire\Rapprochement\RapprochementIndex;
use App\Livewire\Rapprochement\ReleveShow;
use App\Livewire\Tresorerie\EffetsIndex;
use App\Livewire\Tresorerie\JournalCaisse;
use App\Models\Centre;
use App\Models\Client;
use App\Models\ReleveImporte;
use App\Services\Tresorerie;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

function lireClasseur(Export $export): Spreadsheet
{
    $chemin = tempnam(sys_get_temp_dir(), 'cw-xlsx-').'.xlsx';
    file_put_contents($chemin, Excel::raw($export, ExcelFormat::XLSX));

    return IOFactory::load($chemin);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-20 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $regler = app(EnregistrerReglement::class);

    $this->a = factureAbonnement(950_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'compte_comptable' => '411001'])->id]); // 1 131,500
    $this->b = factureAbonnement(250_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Nova Digital', 'compte_comptable' => '411004'])->id]); // 298,500

    $r = fn ($f, string $date, ModeReglement $mode, string $montant, array $extra = []) => $regler->handle($f, ['date' => CarbonImmutable::parse($date), 'mode' => $mode, 'montant' => Money::parse($montant)] + $extra);

    $this->especes = $r($this->a, '2027-03-02', ModeReglement::Especes, '100');
    // Chèque reçu le 05/03 : en retard après 10 jours (le 16/03).
    $this->chequeRetard = $r($this->a, '2027-03-05', ModeReglement::Cheque, '500', ['numero' => '0001234', 'banque' => 'BIAT']);
    // Chèque reçu le 15/03 : encore dans les délais au 20/03.
    $this->chequeRecent = $r($this->a, '2027-03-15', ModeReglement::Cheque, '200', ['numero' => '555', 'banque' => 'STB']);
    // Traites : l'une échue le 18/03, l'autre le 30/04.
    $this->traiteEchue = $r($this->b, '2027-03-01', ModeReglement::Traite, '100', ['numero' => 'T1', 'echeance' => '2027-03-18']);
    $this->traiteAVenir = $r($this->b, '2027-03-01', ModeReglement::Traite, '150', ['numero' => 'T2', 'echeance' => '2027-04-30']);
    $this->virement = $r($this->b, '2027-02-27', ModeReglement::Virement, '10'); // hors mars
});

it('totalise le journal de caisse par mode sur la période', function () {
    $t = app(Tresorerie::class);
    $parMode = $t->parMode(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'));
    $par = $parMode->mapWithKeys(fn ($l) => [$l['mode']->value => [$l['nombre'], $l['montant']->millimes]])->all();

    expect($par['especes'])->toBe([1, 100_000])
        ->and($par['cheque'])->toBe([2, 700_000])
        ->and($par['traite'])->toBe([2, 250_000])
        ->and($par['virement'])->toBe([0, 0])
        ->and($t->total($parMode))->toEqual(['nombre' => 5, 'montant' => Money::ofMillimes(1_050_000)]);

    $cheques = $t->parMode(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'), ModeReglement::Cheque);
    expect($cheques)->toHaveCount(1)->and($t->journal(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'), ModeReglement::Cheque)->count())->toBe(2);
});

it('exporte le journal : feuilles Journal (avec le compte client) et Par mode', function () {
    $book = lireClasseur(new JournalCaisseExport(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31')));

    expect($book->getSheetNames())->toBe(['Journal', 'Par mode']);
    $journal = $book->getSheetByName('Journal');
    $entetes = $journal->rangeToArray('A1:L1')[0];
    expect($entetes)->toContain('Compte', 'Banque', 'Montant', 'Facture', 'Client');

    $compte = array_search('Compte', $entetes, true);
    $montant = array_search('Montant', $entetes, true);
    $lignes = $journal->rangeToArray('A2:L6', null, false, false);
    expect(array_column($lignes, $compte))->toContain('411001', '411004')
        ->and($journal->getCell([$montant + 1, 7])->getValue())->toEqual(1050)
        ->and($journal->getCell([1, 7])->getValue())->toBe('Total');

    $parMode = $book->getSheetByName('Par mode');
    expect($parMode->getCell('A2')->getValue())->toBe('Espèces')
        ->and($parMode->getCell('C2')->getValue())->toEqual(100)
        ->and($parMode->getCell('C2')->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.000');
});

it('liste les chèques et traites à encaisser et repère les retards', function () {
    $t = app(Tresorerie::class);

    expect($t->aEncaisser()->pluck('id')->all())->toEqualCanonicalizing([
        $this->chequeRetard->id, $this->chequeRecent->id, $this->traiteEchue->id, $this->traiteAVenir->id,
    ]);
    expect($t->aEncaisser(etat: 'retard')->pluck('id')->all())->toEqualCanonicalizing([$this->chequeRetard->id, $this->traiteEchue->id])
        ->and($t->aEncaisser(etat: 'a_venir')->pluck('id')->all())->toEqualCanonicalizing([$this->chequeRecent->id, $this->traiteAVenir->id])
        ->and($t->aEncaisser(ModeReglement::Traite)->count())->toBe(2);

    expect($this->chequeRetard->joursRetardEncaissement(10))->toBe(5)
        ->and($this->traiteEchue->joursRetardEncaissement(10))->toBe(2)
        ->and($this->chequeRecent->joursRetardEncaissement(10))->toBe(0);

    $i = $t->indicateurs();
    expect($i['nombre'])->toBe(4)->and($i['montant']->millimes)->toBe(950_000)
        ->and($i['retard'])->toBe(2)->and($i['montant_retard']->millimes)->toBe(600_000)
        ->and($i['cheques'])->toBe(2)->and($i['traites'])->toBe(2);
});

it('applique le délai de retard des chèques réglé dans la fiche du centre', function () {
    Centre::current()->update(['cheque_retard_jours' => 3]);

    expect(app(Tresorerie::class)->aEncaisser(etat: 'retard')->pluck('id')->all())
        ->toEqualCanonicalizing([$this->chequeRetard->id, $this->chequeRecent->id, $this->traiteEchue->id]);
});

it('marque un chèque encaissé depuis la page et l’enlève de la liste', function () {
    Livewire::test(EffetsIndex::class)
        ->assertSee('0001234')
        ->call('ouvrirEncaissement', $this->chequeRetard->id)
        ->assertSet('showEncaisser', true)
        ->set('encaisseLe', '2027-03-04')
        ->call('encaisser')
        ->assertHasErrors('encaisseLe')
        ->set('encaisseLe', '2027-03-19')
        ->call('encaisser')
        ->assertHasNoErrors()
        ->assertSet('showEncaisser', false)
        ->assertDispatched('toast');

    expect($this->chequeRetard->fresh()->rapproche_le->toDateString())->toBe('2027-03-19')
        ->and(app(Tresorerie::class)->aEncaisser()->count())->toBe(3);

    expect(fn () => app(Tresorerie::class)->marquerEncaisse($this->especes, today()))->toThrow(DomainException::class);
});

it('exporte les chèques et traites à encaisser', function () {
    $book = lireClasseur(new EffetsExport(etat: 'retard'));
    $feuille = $book->getSheet(0);

    expect($feuille->getTitle())->toBe('À encaisser')
        ->and($feuille->getHighestDataRow())->toBeGreaterThanOrEqual(4)
        ->and(collect($feuille->rangeToArray('B2:B3'))->flatten()->all())->toEqualCanonicalizing(['0001234', 'T1'])
        ->and($feuille->getCell('J4')->getValue())->toEqual(600);

    Livewire::test(EffetsIndex::class)->call('export')->assertFileDownloaded('cheques-traites-a-encaisser-2027-03-20.xlsx');
});

it('affiche le journal avec ses filtres et télécharge l’export', function () {
    Livewire::withQueryParams(['du' => '2027-03-01', 'au' => '2027-03-31'])
        ->test(JournalCaisse::class)
        ->assertSee('0001234')
        ->assertDontSee($this->virement->facture->numero.' · ', false)
        ->set('mode', 'traite')
        ->assertSee('T1')->assertDontSee('0001234')
        ->call('periode', 'mois_precedent')
        ->assertSet('du', '2027-02-01')
        ->call('export')
        ->assertFileDownloaded('journal-caisse-2027-02-01-au-2027-02-28-traite.xlsx');
});

it('montre les effets à encaisser sur le tableau de bord', function () {
    Livewire::test(Dashboard::class)
        ->assertSee('Chèques et traites à encaisser')
        ->assertSee('dont 2 en retard', false);
});

it('importe un relevé depuis la page et le traite ligne par ligne', function () {
    $fichier = UploadedFile::fake()->createWithContent('releve-mars.csv', implode("\n", [
        'Date opération;Libellé opération;Réf. valeur;COMPTE;Débit;Crédit',
        '19/03/2027;REMISE CHQ 1234;01234;411001;;500,000',
        '19/03/2027;VIR NOVA DIGITAL;;411004;;38,500',
        '19/03/2027;AGIOS;;660000;3,000;',
    ]));

    // L'envoi Livewire simulé perd le contenu du fichier quand l'horloge est avancée :
    // on envoie à l'heure réelle, puis on revient à la date du scénario.
    $this->travelBack();
    $page = Livewire::test(RapprochementIndex::class)->set('fichier', $fichier);
    $this->travelTo(CarbonImmutable::parse('2027-03-20 09:00'));
    $page->call('importer')
        ->assertHasNoErrors()
        ->assertRedirect(route('rapprochement.show', ReleveImporte::query()->sole()));

    $releve = ReleveImporte::query()->sole();
    expect($this->chequeRetard->fresh()->rapproche_le?->toDateString())->toBe('2027-03-19');

    Livewire::test(ReleveShow::class, ['releve' => $releve])
        ->assertSee('Rapproché')
        ->assertSee($this->b->numero)
        ->call('validerTout')
        ->assertDispatched('toast');

    expect((int) $this->b->fresh()->reglements()->where('source', 'releve')->sum('montant'))->toBe(38_500)
        ->and($releve->compteurs()['a_traiter'])->toBe(0);
});

it('refuse un fichier illisible ou sans crédit client, et des lignes collées vides', function () {
    $this->travelBack();
    // Sans le droit de gérer les dépenses, un relevé de débits n'a rien à rapprocher.
    $agent = userWithRole(Role::Accueil);
    $agent->givePermissionTo(Permission::RapprochementGerer->value);
    $this->actingAs($agent);
    Livewire::test(RapprochementIndex::class)
        ->set('fichier', UploadedFile::fake()->createWithContent('releve.csv', "Date;Montant\n01/03/2027;10\n"))
        ->call('importer')
        ->assertHasErrors('fichier')
        ->set('fichier', UploadedFile::fake()->createWithContent('releve.pdf', '%PDF'))
        ->call('importer')
        ->assertHasErrors(['fichier' => 'extensions'])
        ->set('source', 'collage')
        ->set('collage', '01/03/2027;FRAIS;-5')
        ->call('importer')
        ->assertHasErrors('collage');

    expect(ReleveImporte::query()->count())->toBe(0);
});

it('réserve la trésorerie au comptable et à l’admin', function () {
    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('journal.index'))->assertForbidden();
    $this->get(route('effets.index'))->assertForbidden();
    $this->get(route('rapprochement.index'))->assertForbidden();

    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('journal.index'))->assertOk()->assertSee('Journal de caisse');
    $this->get(route('effets.index'))->assertOk()->assertSee('Marquer encaissé');
    $this->get(route('rapprochement.index'))->assertOk()->assertSee('Importer un relevé');
});
