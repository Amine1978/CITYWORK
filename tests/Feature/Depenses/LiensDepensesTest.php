<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutDepense;
use App\Enums\StatutLigneReleve;
use App\Exports\JournalCaisseExport;
use App\Livewire\Direction\DirectionIndex;
use App\Livewire\Rapprochement\DebitsReleve;
use App\Livewire\Rapprochement\ReleveShow;
use App\Livewire\Tresorerie\JournalCaisse;
use App\Models\CaisseMouvement;
use App\Models\Client;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\DepensePaiement;
use App\Models\DepenseRecurrente;
use App\Models\Fournisseur;
use App\Models\ReleveImporte;
use App\Services\Comptabilite\Ecritures;
use App\Services\Depenses\Caisse;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Services\Direction\PeriodeDirection;
use App\Services\Direction\RapportDirection;
use App\Services\Direction\Resultat;
use App\Services\Rapprochement\LecteurReleve;
use App\Services\Rapprochement\Rapprochement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->service = app(Depenses::class);
    $this->fournisseur = Fournisseur::query()->create(['nom' => 'Topnet', 'compte_comptable' => '401001']);
    $this->depense = fn (int $ht, array $extra = []) => $this->service->enregistrer($extra + [
        'fournisseur_id' => $this->fournisseur->id, 'categorie_id' => DepenseCategorie::query()->where('compte', '626')->value('id'), 'libelle' => 'Internet',
        'numero_piece' => null, 'date' => CarbonImmutable::parse('2027-03-02'), 'echeance' => CarbonImmutable::parse('2027-03-20'), 'tva_deductible' => true,
    ], MontantsDepense::duHt(Money::ofMillimes($ht), 1900, Money::ofMillimes(1_000)));
    $this->payer = fn (Depense $d, string $montant, ModeReglement $mode, array $extra = []) => $this->service->payer($d, $extra + [
        'date' => CarbonImmutable::parse('2027-03-05'), 'mode' => $mode, 'montant' => Money::parse($montant)]);
    $this->importer = fn (string $lignes): ReleveImporte => app(Rapprochement::class)->importer(app(LecteurReleve::class)->lireCollage($lignes), 'x', 'collage');
    $this->jour = fn (string $d) => CarbonImmutable::parse($d);
});

it('passe les écritures d’achat, de paiement et de retenue, équilibrées', function () {
    $d = ($this->depense)(100_000, ['numero_piece' => 'T-900']); // HT 100, TVA 19, timbre 1 : net 120
    ($this->payer)($d, '58,100', ModeReglement::Virement, ['rs_taux' => 1000, 'rs_base' => 'ttc']); // retenue 11,900
    ($this->payer)($d, '20', ModeReglement::Especes);
    $traite = ($this->payer)($d, '30', ModeReglement::Traite, ['numero' => '5', 'echeance' => ($this->jour)('2027-03-08')]);
    $this->service->marquerDebite($traite, ($this->jour)('2027-03-09'));
    DepensePaiement::query()->retenues()->sole()->update(['reverse_le' => '2027-03-10']);
    CaisseMouvement::query()->create(['type' => 'versement', 'date' => '2027-03-06', 'montant' => Money::parse('5')]);
    ($this->depense)(50_000, ['tva_deductible' => false]);

    $s = app(Ecritures::class);
    $e = $s->periode(($this->jour)('2027-03-01'), ($this->jour)('2027-03-31'));
    $soldes = collect($s->balance($e))->map(fn ($l) => $l['solde']);
    $achat = $e->where('piece', $d->piece())->mapWithKeys(fn ($l) => [$l['journal'].':'.$l['compte'] => [$l['debit'], $l['credit']]])->all();

    expect($s->desequilibres($e))->toBe([])
        ->and($achat)->toBe(['AC:626' => [101_000, 0], 'AC:4366' => [19_000, 0], 'AC:401001' => [0, 120_000]])
        ->and($soldes['626'])->toBe(161_500)   // 101 + 60,500 (TVA non déductible comprise)
        ->and($soldes['401001'])->toBe(-60_500)
        ->and($soldes['403'])->toBe(0)->and($soldes['432'])->toBe(0)
        ->and($soldes['54'])->toBe(-25_000)
        ->and($soldes['532'])->toBe(-58_100 - 30_000 - 11_900 + 5_000);
});

it('tient le solde de caisse à partir du dernier comptage', function () {
    $facture = factureAbonnement(100_000, ['client_id' => Client::factory()->create()->id]);
    CaisseMouvement::query()->create(['type' => 'comptage', 'date' => '2027-03-08', 'montant' => Money::parse('200')]);
    $d = ($this->depense)(100_000);
    ($this->payer)($d, '20', ModeReglement::Especes); // 05/03 : avant le comptage
    ($this->payer)($d, '30', ModeReglement::Especes, ['date' => ($this->jour)('2027-03-09')]);
    app(EnregistrerReglement::class)->handle($facture, ['date' => ($this->jour)('2027-03-10'), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('50')]);

    $c = app(Caisse::class);
    $p = $c->periode(($this->jour)('2027-03-01'), ($this->jour)('2027-03-31'));
    expect($c->soldeAu(($this->jour)('2027-03-07')))->toBe(-20_000)->and($c->soldeAu(($this->jour)('2027-03-08')))->toBe(200_000)
        ->and($c->soldeAu(($this->jour)('2027-03-31')))->toBe(220_000)
        ->and($p['fin']->millimes)->toBe(220_000)->and($p['debut']->millimes)->toBe(0)
        ->and(array_column($p['mouvements'], 'solde'))->toBe([-20_000, 200_000, 170_000, 220_000])
        ->and($p['mouvements'][1]['ecart'])->toBe(220_000)
        ->and($p['entrees']->millimes)->toBe(50_000)->and($p['sorties']->millimes)->toBe(50_000);

    Livewire::test(JournalCaisse::class)->set('vue', 'sorties')->assertSee('Internet')->set('vue', 'caisse')->assertSee('Comptage de caisse')
        ->call('nouveauMouvement')->set('mvtMontant', '70')->call('enregistrerMouvement')->assertHasNoErrors();
    expect($c->soldeAu(($this->jour)('2027-03-31')))->toBe(150_000);

    $feuilles = (new JournalCaisseExport(($this->jour)('2027-03-01'), ($this->jour)('2027-03-31'), null, true))->sheets();
    expect(array_map(fn ($f) => $f->title(), $feuilles))->toBe(['Journal', 'Par mode', 'Sorties', 'Caisse']);
});

it('rapproche les débits : chèque émis reconnu, paiement saisi ou dépense proposés, doublons', function () {
    $a = ($this->depense)(100_000);
    $cheque = ($this->payer)($a, '120', ModeReglement::Cheque, ['numero' => '77']);
    $b = ($this->depense)(200_000);
    $virement = ($this->payer)($b, '239', ModeReglement::Virement);
    $c = ($this->depense)(300_000, ['numero_piece' => 'T-4501']); // net 358

    $releve = ($this->importer)("06/03/2027;REMISE CHQ 0000077;-120;0000077\n07/03/2027;VIR EMIS TOPNET;-239\n08/03/2027;PRLV TOPNET T-4501;-358\n08/03/2027;PRLV TOPNET T-4501;-358\n09/03/2027;COMMISSION TENUE DE COMPTE;-11,900");
    $l = $releve->debits()->get();

    expect($releve->lignes()->count())->toBe(0)->and($l->pluck('statut')->all())->toBe([StatutLigneReleve::Rapprochee, StatutLigneReleve::ATraiter,
        StatutLigneReleve::ATraiter, StatutLigneReleve::Doublon, StatutLigneReleve::ATraiter])
        ->and($cheque->fresh()->rapproche_le->toDateString())->toBe('2027-03-06')
        ->and($l[1]->depense_paiement_id)->toBe($virement->id)->and($virement->fresh()->rapproche_le)->toBeNull()
        ->and($l[2]->depense_id)->toBe($c->id)->and($l[2]->score)->toBe(10)
        ->and($l[4]->depense_id)->toBeNull();

    $ecran = Livewire::test(DebitsReleve::class, ['releve' => $releve])->assertSee('Paiement déjà saisi');
    $ecran->call('valider', $l[1]->id)->call('valider', $l[2]->id);
    expect($virement->fresh()->rapproche_le->toDateString())->toBe('2027-03-07')
        ->and($c->fresh()->statut)->toBe(StatutDepense::Payee)
        ->and(DepensePaiement::query()->count())->toBe(3);

    // Frais bancaires : catégorie proposée, dépense créée et payée du montant débité.
    $ecran->call('ouvrirCreation', $l[4]->id)->assertSet('categorie_id', (string) DepenseCategorie::query()->where('compte', '627')->value('id'))
        ->call('creer')->assertHasNoErrors();
    $frais = Depense::query()->latest('id')->first();
    expect($frais->net->millimes)->toBe(11_900)->and($frais->total_ht->millimes)->toBe(10_000)->and($frais->statut)->toBe(StatutDepense::Payee)
        ->and($releve->debits()->where('statut', 'a_traiter')->count())->toBe(0);

    // Chèque débité sans n° au relevé : le chèque saisi du même montant est proposé, pas rapproché d'office.
    $sansNumero = ($this->payer)(($this->depense)(400_000), '477', ModeReglement::Cheque, ['numero' => '88']);
    $ligne = ($this->importer)('09/03/2027;REMISE CHQ;-477')->debits()->sole();
    expect($ligne->depense_paiement_id)->toBe($sansNumero->id)->and($sansNumero->fresh()->rapproche_le)->toBeNull();

    Livewire::test(ReleveShow::class, ['releve' => $releve])->assertSee('Débits et dépenses');
    $this->get(route('rapprochement.show', $releve))->assertOk();
    expect(($this->importer)('07/03/2027;VIR EMIS TOPNET;-239')->debits()->sole()->statut)->toBe(StatutLigneReleve::Doublon);
});

it('calcule résultat, marge, investissements à part et n’inclut pas les dépenses à confirmer', function () {
    factureAbonnement(500_000, ['client_id' => Client::factory()->create()->id]);
    ($this->depense)(100_000); // coût 101
    ($this->depense)(900_000, ['categorie_id' => DepenseCategorie::query()->where('charge', false)->value('id')]);
    DepenseRecurrente::query()->create(['categorie_id' => DepenseCategorie::query()->value('id'), 'libelle' => 'Loyer', 'total_ht' => Money::parse('50'), 'jour' => 15, 'prochain_mois' => '2027-03']);
    $this->service->preparer();

    $p = PeriodeDirection::pour('2027-03', 'mois');
    $r = app(RapportDirection::class)->resultat($p);
    $ca = $r['mois']['ca']->millimes;
    expect($ca)->toBeGreaterThan(0)->and($r['mois']['charges']->millimes)->toBe(101_000)
        ->and($r['mois']['resultat']->millimes)->toBe($ca - 101_000)
        ->and($r['investissements']->millimes)->toBe(901_000)->and($r['a_confirmer'])->toBe(1)
        ->and($r['categories'][0]['part'])->toBe(100.0);

    Livewire::test(DirectionIndex::class)->set('onglet', 'resultat')->assertOk()->assertSee('Dépenses par catégorie');
    expect(app(RapportDirection::class)->pdf($p))->toStartWith('%PDF');
});

it('prévoit les sorties : échéances, récurrences, effets émis, retenues, retards à part', function () {
    ($this->depense)(100_000); // 120,000 au 20/03
    ($this->depense)(200_000, ['date' => ($this->jour)('2027-02-01'), 'echeance' => ($this->jour)('2027-02-15')]); // 239,000 en retard
    $c = ($this->depense)(100_000);
    ($this->payer)($c, '108,100', ModeReglement::Cheque, ['numero' => '1', 'rs_taux' => 1000, 'rs_base' => 'ttc']);
    DepenseRecurrente::query()->create(['categorie_id' => DepenseCategorie::query()->value('id'), 'libelle' => 'Loyer', 'total_ht' => Money::parse('50'), 'jour' => 15, 'prochain_mois' => '2027-03']);
    $this->service->preparer(); // mars en brouillon

    $s = app(Resultat::class)->sorties(CarbonImmutable::today());
    $f = fn (int $i) => array_map(fn (string $k) => $s['mois'][$i][$k]->millimes, ['depenses', 'recurrentes', 'effets', 'retenues', 'total']);
    expect($f(0))->toBe([120_000, 50_000, 108_100, 0, 278_100])
        ->and($f(1))->toBe([0, 50_000, 0, 11_900, 61_900])
        ->and($f(3))->toBe([0, 50_000, 0, 0, 50_000])
        ->and($s['retard']->millimes)->toBe(239_000);
});
