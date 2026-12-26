<?php

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatutDepense;
use App\Exports\DepensesExport;
use App\Livewire\Depenses\BudgetsIndex;
use App\Livewire\Depenses\DepenseIndex;
use App\Livewire\Depenses\DepenseShow;
use App\Livewire\Depenses\FormulaireDepense;
use App\Livewire\Depenses\FormulairePaiement;
use App\Livewire\Depenses\FournisseursIndex;
use App\Livewire\Depenses\RecurrentesIndex;
use App\Livewire\Depenses\RetenuesOpereesIndex;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\DepensePaiement;
use App\Models\DepenseRecurrente;
use App\Models\Fournisseur;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Comptable));
    $this->loyer = DepenseCategorie::query()->where('compte', '613')->sole();
    $this->fournisseur = Fournisseur::query()->create(['nom' => 'Immobilière du Lac', 'compte_comptable' => '401001', 'matricule_fiscal' => '7654321/B']);
    $this->service = app(Depenses::class);
    $this->depense = fn (int $ht = 1_000_000, array $extra = []) => $this->service->enregistrer($extra + [
        'fournisseur_id' => $this->fournisseur->id, 'categorie_id' => $this->loyer->id, 'libelle' => 'Loyer', 'numero_piece' => null,
        'date' => CarbonImmutable::parse('2027-03-01'), 'echeance' => null, 'tva_deductible' => true,
    ], MontantsDepense::duHt(Money::ofMillimes($ht), 1900, Money::zero()));
});

it('calcule HT, TVA et coût depuis le HT ou le total payé, sans perdre un millime', function () {
    $m = MontantsDepense::duTotal(Money::ofMillimes(100_000), 1900, Money::ofMillimes(1_000));
    expect($m->ht->millimes)->toBe(83_193)->and($m->tva->millimes)->toBe(15_807)->and($m->net()->millimes)->toBe(100_000)
        ->and($m->cout(true)->millimes)->toBe(84_193)->and($m->cout(false)->millimes)->toBe(100_000);
    expect(MontantsDepense::duHt(Money::ofMillimes(1_000_000), 1900, Money::zero())->net()->millimes)->toBe(1_190_000);
});

it('paie en plusieurs fois, jamais au-delà du reste, et recalcule le statut', function () {
    $d = ($this->depense)();
    $payer = fn (string $montant) => $this->service->payer($d, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement, 'montant' => Money::parse($montant)]);

    $premier = $payer('190');
    expect($d->fresh()->statut)->toBe(StatutDepense::Partiel)->and($d->fresh()->reste()->millimes)->toBe(1_000_000)
        ->and(fn () => $payer('1000,001'))->toThrow(DomainException::class);
    $payer('1000');
    expect($d->fresh()->statut)->toBe(StatutDepense::Payee)->and(fn () => $payer('1'))->toThrow(DomainException::class);

    $this->service->supprimerPaiement($premier);
    expect($d->fresh()->statut)->toBe(StatutDepense::Partiel)->and($d->fresh()->montant_regle->millimes)->toBe(1_000_000)
        ->and(fn () => $this->service->supprimer($d))->toThrow(DomainException::class);
});

it('retient à la source et solde la dépense avec le paiement', function () {
    $d = ($this->depense)(); // TTC 1 190,000 ; 10 % = 119,000
    $this->service->payer($d, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement, 'montant' => Money::parse('1071'), 'rs_taux' => 1000, 'rs_base' => 'ttc']);

    $rs = DepensePaiement::query()->retenues()->sole();
    expect($d->fresh()->statut)->toBe(StatutDepense::Payee)->and($rs->montant->millimes)->toBe(119_000)
        ->and(RetenuesOpereesIndex::aReverser()->millimes)->toBe(119_000);

    // Montant figé tant que la retenue existe.
    expect(fn () => $this->service->enregistrer(['fournisseur_id' => $this->fournisseur->id, 'categorie_id' => $this->loyer->id, 'libelle' => 'Loyer', 'numero_piece' => null,
        'date' => $d->date, 'echeance' => null, 'tva_deductible' => true], MontantsDepense::duHt(Money::parse('2000'), 1900, Money::zero()), $d))->toThrow(DomainException::class);

    $pdf = $this->get(route('depenses.retenue-pdf', $rs))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF');
    $this->get(route('depenses.retenue-pdf', DepensePaiement::query()->sorties()->sole()))->assertNotFound();

    Livewire::test(RetenuesOpereesIndex::class)->assertSee('Immobilière du Lac')
        ->call('ouvrirReversement')->assertSet('showReverser', false)
        ->set('selection', [(string) $rs->id])->call('ouvrirReversement')
        ->set('reverseLe', '2027-03-09')->call('reverser')->assertHasErrors('reverseLe')
        ->set('reverseLe', '2027-03-10')->call('reverser')->assertHasNoErrors();
    expect($rs->fresh()->reverse_le->toDateString())->toBe('2027-03-10')->and(RetenuesOpereesIndex::aReverser()->isZero())->toBeTrue()
        ->and(fn () => $this->service->supprimerPaiement($rs->fresh()))->toThrow(DomainException::class);
});

it('refuse deux fois la même facture d’un fournisseur', function () {
    ($this->depense)(1_000, ['numero_piece' => 'F-77']);
    expect(fn () => ($this->depense)(2_000, ['numero_piece' => 'F-77']))->toThrow(DomainException::class, 'F-77');
});

it('enregistre un petit achat en espèces en une seule étape, avec son justificatif', function () {
    Storage::fake('local');
    Livewire::test(FormulaireDepense::class)
        ->dispatch('depense-nouvelle')->assertSet('ouvert', true)
        ->set('categorie_id', (string) DepenseCategorie::query()->where('nom', 'Fournitures et consommables')->value('id'))
        ->set('libelle', 'Café')->set('lignes.0.montant', '23,800')->set('payee', true)
        ->set('fichiers', [UploadedFile::fake()->image('ticket.jpg')])
        ->call('enregistrer')->assertHasNoErrors()->assertSet('ouvert', false);

    $d = Depense::query()->sole();
    expect($d->statut)->toBe(StatutDepense::Payee)->and($d->total_ht->millimes)->toBe(20_000)->and($d->tva->millimes)->toBe(3_800)
        ->and($d->paiements->sole()->mode)->toBe(ModeReglement::Especes);
    $f = $d->fichiers->sole();
    Storage::disk('local')->assertExists($f->fichier);
    $this->get(route('depenses.fichier', $f))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->service->supprimerPaiement($d->paiements->sole());
    $this->service->supprimer($d);
    Storage::disk('local')->assertMissing($f->fichier);
});

it('refuse un justificatif d’un autre format et une date de paiement à venir', function () {
    Livewire::test(FormulaireDepense::class)->dispatch('depense-nouvelle')
        ->set('categorie_id', (string) $this->loyer->id)->set('libelle', 'X')->set('lignes.0.montant', '10')->set('payee', true)->set('date', '2027-03-11')
        ->set('fichiers', [UploadedFile::fake()->create('script.html', 1)])
        ->call('enregistrer')->assertHasErrors(['date', 'fichiers.0']);
    expect(Depense::query()->count())->toBe(0);
});

it('propose le reste moins la retenue dans le tiroir de paiement', function () {
    $d = ($this->depense)();
    Livewire::test(FormulairePaiement::class)->dispatch('depense-payer', id: $d->id)
        ->assertSet('montant', '1190,000')->set('retenir', true)->set('rs_code', 'RS1_000002')->assertSet('retenue', 'ttc:1000')->assertSet('montant', '1071,000')
        ->set('mode', 'cheque')->call('payer')->assertHasErrors('numero')
        ->set('numero', '0099')->call('payer')->assertHasNoErrors();
    expect($d->fresh()->statut)->toBe(StatutDepense::Payee);

    Livewire::test(DepenseShow::class, ['depense' => $d->fresh()])->assertSee('0099')
        ->call('ouvrirDebit', DepensePaiement::query()->sorties()->value('id'))->set('debiteLe', '2027-03-10')->call('marquerDebite')->assertHasNoErrors();
    expect(DepensePaiement::query()->aDebiter()->count())->toBe(0);
});

it('prépare les dépenses récurrentes une seule fois, à confirmer', function () {
    $r = DepenseRecurrente::query()->create(['fournisseur_id' => $this->fournisseur->id, 'categorie_id' => $this->loyer->id, 'libelle' => 'Loyer',
        'total_ht' => Money::parse('1000'), 'tva' => Money::parse('190'), 'jour' => 31, 'prochain_mois' => '2027-02']);
    $this->artisan('citywork:depenses')->assertSuccessful();
    $this->artisan('citywork:depenses')->assertSuccessful();

    $preparees = Depense::query()->orderBy('periode')->get();
    expect($preparees->map(fn ($d) => $d->date->toDateString())->all())->toBe(['2027-02-28', '2027-03-31'])
        ->and($r->fresh()->prochain_mois)->toBe('2027-04')
        ->and(Depense::query()->confirmees()->count())->toBe(0)
        ->and(fn () => $this->service->payer($preparees[0], ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement, 'montant' => Money::parse('1')]))->toThrow(DomainException::class);

    Livewire::test(DepenseIndex::class)->assertSee('Loyer – Février 2027')->call('confirmer', $preparees[0]->id)->call('supprimer', $preparees[1]->id);
    $this->artisan('citywork:depenses');
    expect(Depense::query()->sole()->statut)->toBe(StatutDepense::APayer); // écartée : pas reproposée
});

it('avance selon la fréquence, s’arrête au dernier mois et ne rattrape pas une pause', function () {
    $r = new DepenseRecurrente(['prochain_mois' => '2027-01', 'frequence' => 3, 'fin_mois' => '2027-07', 'actif' => true]);
    expect($r->moisJusqua('2027-12'))->toBe(['2027-01', '2027-04', '2027-07']);

    Livewire::test(RecurrentesIndex::class)->call('nouvelle')->set('libelle', 'Internet')->set('categorie_id', (string) $this->loyer->id)
        ->set('montant', '100')->call('enregistrer')->assertHasNoErrors();
    $r = DepenseRecurrente::query()->sole();
    expect($r->net()->millimes)->toBe(119_000)->and(Depense::query()->count())->toBe(1);
    Livewire::test(RecurrentesIndex::class)->call('basculer', $r->id);
    $this->travelTo(CarbonImmutable::parse('2027-07-02'));
    Livewire::test(RecurrentesIndex::class)->call('basculer', $r->id);
    expect($r->fresh()->prochain_mois)->toBe('2027-07');
});

it('suit les budgets du mois et signale un dépassement', function () {
    $this->loyer->update(['budget_mensuel' => Money::parse('1500')]);
    $a = ($this->depense)();
    expect($this->service->depassement($a->load('categorie')))->toBeNull();
    $b = ($this->depense)(700_000);
    expect($this->service->depassement($b->load('categorie'))->millimes)->toBe(200_000);

    $ligne = collect($this->service->budgets(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31')))->firstWhere('depasse', true);
    expect($ligne['taux'])->toBe(113)->and($ligne['ecart']->millimes)->toBe(-200_000);
    Livewire::test(BudgetsIndex::class)->assertSee('Dépassé')
        ->call('modifier', $this->loyer->id)->set('budget', '')->call('enregistrer')->assertHasNoErrors();
    expect($this->loyer->fresh()->budget_mensuel)->toBeNull();
    Livewire::test(BudgetsIndex::class)->call('nouvelle')->set('nom', 'Sécurité')->set('compte', '615')->set('budget', '80')->call('enregistrer')->assertHasNoErrors();
    expect(DepenseCategorie::query()->where('nom', 'Sécurité')->sole()->budget_mensuel->millimes)->toBe(80_000);
    Livewire::test(BudgetsIndex::class)->call('supprimer', $this->loyer->id);
    expect($this->loyer->fresh())->not->toBeNull();
});

it('gère les fournisseurs : compte 401 proposé et unique, matricule chiffré, suppression protégée', function () {
    Livewire::test(FournisseursIndex::class)->call('nouveau')->assertSet('compte_comptable', '401002')
        ->set('nom', 'STEG')->set('compte_comptable', '401001')->call('enregistrer')->assertHasErrors('compte_comptable')
        ->set('compte_comptable', '401002')->set('matricule_fiscal', '111')->call('enregistrer')->assertHasNoErrors();
    expect(DB::table('fournisseurs')->where('nom', 'STEG')->value('matricule_fiscal'))->not->toContain('111');

    ($this->depense)();
    Livewire::test(FournisseursIndex::class)->assertSee(Money::parse('1190')->format(false))->call('supprimer', $this->fournisseur->id);
    expect($this->fournisseur->fresh())->not->toBeNull();
});

it('réserve les dépenses à l’administrateur et au comptable, saisie retirable', function () {
    $d = ($this->depense)();
    $routes = ['depenses.index', 'depenses.recurrentes', 'depenses.fournisseurs', 'depenses.budgets', 'depenses.retenues', 'depenses.tej'];
    foreach ($routes as $r) {
        $this->get(route($r))->assertOk();
    }
    $this->get(route('depenses.show', $d))->assertOk()->assertSee('Loyer');

    $this->actingAs(userWithRole(Role::Accueil));
    foreach ($routes as $r) {
        $this->get(route($r))->assertForbidden();
    }

    $lecteur = userWithRole(Role::Accueil);
    $lecteur->givePermissionTo(Permission::DepensesVoir->value);
    $this->actingAs($lecteur);
    $this->get(route('depenses.index'))->assertOk()->assertDontSee('Nouvelle dépense');
    Livewire::test(DepenseIndex::class)->call('supprimer', $d->id)->assertForbidden();
    expect($d->fresh())->not->toBeNull();
});

it('exporte les dépenses et les filtre', function () {
    ($this->depense)(1_000_000, ['numero_piece' => 'F-1']);
    ($this->depense)(500_000, ['date' => CarbonImmutable::parse('2027-02-01'), 'libelle' => 'Ancien loyer']);
    Livewire::test(DepenseIndex::class)->set('mois', '2027-02')->assertSee('Ancien loyer')->assertDontSee('F-1')
        ->set('mois', '')->set('search', 'F-1')->assertDontSee('Ancien loyer')->set('etat', 'retard')->assertSee('F-1')
        ->call('export')->assertFileDownloaded();
});

it('accepte plusieurs taux de TVA sur une même facture', function () {
    // Total payé saisi d'abord, puis second taux : la première ligne passe en HT.
    $f = Livewire::test(FormulaireDepense::class)->dispatch('depense-nouvelle')
        ->set('categorie_id', (string) $this->loyer->id)->set('libelle', 'Facture mixte')->set('lignes.0.montant', '119')
        ->call('ajouterLigne')->assertSet('base', 'ht')->assertSet('lignes.0.montant', '100,000')->assertSet('lignes.1.taux', '1300')
        ->set('lignes.1.taux', '700')->set('lignes.1.montant', '200')
        ->call('ajouterLigne')->set('lignes.2.taux', '700')->set('lignes.2.montant', '50,005')
        ->call('ajouterLigne')->set('lignes.3.taux', 'libre')->set('lignes.3.montant', '10')
        ->call('enregistrer')->assertHasErrors('lignes.3.tva')
        ->set('lignes.3.tva', '0,5')->set('avecTimbre', true)
        ->call('enregistrer')->assertHasNoErrors();

    $d = Depense::query()->sole();
    // 7 % calculé une seule fois sur 250,005 : 17,500.
    expect($d->lignes_tva)->toEqual([['taux' => 1900, 'ht' => 100_000, 'tva' => 19_000], ['taux' => 700, 'ht' => 250_005, 'tva' => 17_500], ['taux' => null, 'ht' => 10_000, 'tva' => 500]])
        ->and($d->total_ht->millimes)->toBe(360_005)->and($d->tva->millimes)->toBe(37_000)
        ->and($d->net->millimes)->toBe(398_005)->and($d->cout->millimes)->toBe(361_005);

    $f->dispatch('depense-modifier', id: $d->id)->assertCount('lignes', 3)->assertSet('lignes.1.taux', '700')
        ->call('retirerLigne', 2)->assertCount('lignes', 2)->call('enregistrer')->assertHasNoErrors();
    expect($d->refresh()->net->millimes)->toBe(387_505)->and($d->ventilation())->toHaveCount(2);
    Livewire::test(DepenseShow::class, ['depense' => $d])->assertSee('19 %')->assertSee('7 %');

    $feuille = (new DepensesExport(Depense::query()->with(['fournisseur', 'categorie', 'paiements'])->get()))->sheets()[1];
    expect($feuille->title())->toBe('TVA par taux');
});

it('garde au millime près la TVA d’un total payé quand on modifie la dépense', function () {
    $d = $this->service->enregistrer(['fournisseur_id' => null, 'categorie_id' => $this->loyer->id, 'libelle' => 'Ticket', 'numero_piece' => null,
        'date' => CarbonImmutable::parse('2027-03-01'), 'echeance' => null, 'tva_deductible' => true], MontantsDepense::duTotal(Money::ofMillimes(10_003), 1900, Money::zero()));
    Livewire::test(FormulaireDepense::class)->dispatch('depense-modifier', id: $d->id)->call('enregistrer')->assertHasNoErrors();
    expect($d->refresh()->net->millimes)->toBe(10_003);
});
