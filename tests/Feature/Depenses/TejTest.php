<?php

use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutDepense;
use App\Exports\RetenuesTejExport;
use App\Livewire\Depenses\DeclarationTejIndex;
use App\Livewire\Depenses\FormulaireDepense;
use App\Livewire\Depenses\FormulairePaiement;
use App\Livewire\Depenses\FournisseursIndex;
use App\Mail\DeclarationTejMail;
use App\Models\Centre;
use App\Models\DeclarationTej;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\DepensePaiement;
use App\Models\DepenseRecurrente;
use App\Models\Fournisseur;
use App\Models\ReleveImporte;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Services\Rapprochement\LigneBrute;
use App\Services\Rapprochement\RapprochementDebits;
use App\Services\Tej\CertificatTej;
use App\Services\Tej\DeclarationsTej;
use App\Services\Tej\FichierTej;
use App\Support\Money;
use App\Support\Tej;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Comptable));
    Centre::current()->update(['matricule_fiscal' => '1234567/X/A/M/000']);
    $this->categorie = DepenseCategorie::query()->where('compte', '613')->sole();
    $this->fournisseur = Fournisseur::query()->create(['nom' => 'Immobilière & Cie « L\'Orée »', 'compte_comptable' => '401001', 'matricule_fiscal' => '7654321/B/A/M/000',
        'adresse' => 'Rue de l’Énergie ; n° 5 -- Tunis', 'email' => 'contact@immo.example', 'telephone' => '71 000 000']);
    $this->service = app(Depenses::class);
    $this->tej = app(DeclarationsTej::class);
    $this->payee = function (array $extra = [], ?MontantsDepense $m = null, string $date = '2027-02-15', ?Fournisseur $f = null) {
        $rs = $extra + ['rs_taux' => 1000, 'rs_base' => 'ttc', 'rs_code' => 'RS1_000002'];
        $jour = CarbonImmutable::parse($date);
        $d = $this->service->enregistrer(['fournisseur_id' => ($f ?? $this->fournisseur)->id, 'categorie_id' => $this->categorie->id, 'libelle' => 'Loyer', 'numero_piece' => null,
            'date' => $jour, 'echeance' => null, 'tva_deductible' => true], $m ?? MontantsDepense::duHt(Money::ofMillimes(1_000_000), 1900, Money::ofMillimes(1_000)));
        $this->service->payer($d, ['date' => $jour, 'mode' => ModeReglement::Virement, 'montant' => $d->net->minus(Depenses::retenue($d, $rs['rs_taux'], $rs['rs_base']))] + $rs);

        return $d->paiements()->retenues()->sole();
    };
    $this->x = fn (DeclarationTej $d) => new SimpleXMLElement($d->xml);
});

it('n’utilise que des codes du schéma officiel', function () {
    $xsd = file_get_contents(resource_path('tej/TEJRSCodesOperations_v1.0.xsd'));
    foreach (array_keys(config('tej.codes')) as $code) {
        expect($xsd)->toContain('value="'.$code.'"')->and(__('tej.codes.'.$code))->not->toStartWith('tej.');
    }
    expect(Tej::decimal(150))->toBe('1.5')->and(Tej::decimal(50))->toBe('0.5')->and(Tej::decimal(1000))->toBe('10')->and(Tej::decimal(1905))->toBe('19.05')
        ->and(Tej::texte("L'OR & l’été -- /* n°5; http://x"))->not->toMatch("/['&;*]|--|\/\/|[^\x20-\x7E]/");
});

it('crée le fichier initial, conforme au schéma officiel, au millime', function () {
    $rs = ($this->payee)();
    $d = $this->tej->preparer('2027-02');
    expect($d->fichier)->toBe('1234567X-2027-02-0.xml')->and(FichierTej::erreurs($d->xml))->toBe([])
        ->and($d->xml)->not->toMatch('/[^\x00-\x7E]|<!--/')
        ->and(DB::table('declarations_tej')->value('xml'))->not->toContain('7654321B');

    $x = ($this->x)($d);
    $c = $x->AjouterCertificats->Certificat;
    $o = $c->ListeOperations->Operation;
    expect((string) $x->Declarant->Identifiant)->toBe('1234567X')->and((string) $x->Declarant->CategorieContribuable)->toBe('PM')
        ->and((string) $x->ReferenceDeclaration->ActeDepot)->toBe('0')->and((string) $x->ReferenceDeclaration->MoisDepot)->toBe('02')
        ->and((string) $c->Beneficiaire->IdTaxpayer->MatriculeFiscal->Identifiant)->toBe('7654321B')
        ->and((string) $c->DatePayement)->toBe('15/02/2027')->and((string) $c->Ref_certif_chez_declarant)->toBe($rs->piece())
        ->and((string) $o['IdTypeOperation'])->toBe('RS1_000002')
        ->and([(string) $o->MontantHT, (string) $o->TauxRS, (string) $o->TauxTVA, (string) $o->MontantTVA, (string) $o->MontantTTC, (string) $o->MontantRS, (string) $o->MontantNetServi])
        ->toBe(['1000000', '10', '19', '190000', '1190000', '119000', '1071000']); // timbre exclu
});

it('déclare une opération par taux de TVA, dont la somme fait la retenue', function () {
    $m = MontantsDepense::parTaux([
        ['ht' => Money::ofMillimes(1_000_333), 'taux' => 1900, 'tva' => Money::zero()], ['ht' => Money::ofMillimes(250_111), 'taux' => 700, 'tva' => Money::zero()],
        ['ht' => Money::ofMillimes(33_337), 'taux' => 0, 'tva' => Money::zero()],
    ], Money::zero());
    $rs = ($this->payee)(['rs_taux' => 150, 'rs_code' => 'RS7_000001'], $m);
    $c = ($this->x)($this->tej->preparer('2027-02'))->AjouterCertificats->Certificat;
    $somme = 0;
    foreach ($c->ListeOperations->Operation as $o) {
        $somme += (int) $o->MontantRS;
        expect((int) $o->MontantNetServi)->toBe((int) $o->MontantTTC - (int) $o->MontantRS)->and((string) $o->TauxRS)->toBe('1.5');
    }
    expect($c->ListeOperations->Operation->count())->toBe(3)->and($somme)->toBe($rs->montant->millimes)->and((int) $c->TotalPayement->TotalMontantRS)->toBe($somme);
});

it('déclare une CIN avec la date de naissance, et une retenue sur la TVA en taxe additionnelle', function () {
    $f = Fournisseur::query()->create(['nom' => 'Ali Ben Mohamed', 'compte_comptable' => '401002', 'matricule_fiscal' => '01234567', 'adresse' => 'Tunis', 'email' => 'ali@x.example', 'telephone' => '1']);
    $rs = ($this->payee)(['rs_taux' => 2500, 'rs_base' => 'tva', 'rs_code' => 'RS2_000005'], null, '2027-02-15', $f);
    expect(CertificatTej::pour($rs)->problemes)->toBe(['naissance'])->and(fn () => $this->tej->preparer('2027-02'))->toThrow(DomainException::class);

    $f->update(['date_naissance' => '1980-05-20']);
    expect(DB::table('fournisseurs')->where('id', $f->id)->value('date_naissance'))->not->toContain('1980');
    $c = ($this->x)($this->tej->preparer('2027-02'))->AjouterCertificats->Certificat;
    $o = $c->ListeOperations->Operation;
    expect((string) $c->Beneficiaire->IdTaxpayer->CIN->DateNaissance)->toBe('20/05/1980')->and((string) $o->MontantRS)->toBe('0')
        ->and((string) $o->TaxeAdditionnelle)->toBe('47500')->and((string) $o->TaxeAdditionnelle['Code'])->toBe('RSTVA25')->and((string) $o->MontantNetServi)->toBe('1142500')
        ->and((string) $c->TotalPayement->TotalTaxes->TotalTaxeAdditionnelle['Montant'])->toBe('47500');
});

it('signale tout ce qui manque et refuse le fichier', function () {
    $f = Fournisseur::query()->create(['nom' => 'Incomplet', 'compte_comptable' => '401003', 'matricule_fiscal' => '7654321B']);
    $rs = ($this->payee)(['rs_code' => null], null, '2027-02-15', $f);
    expect(CertificatTej::pour($rs)->problemes)->toBe(['code', 'personne', 'adresse', 'email', 'telephone']);
    Livewire::test(DeclarationTejIndex::class)->assertSet('mois', '2027-02')->assertSee(__('tej.problemes.adresse'))->assertSee(route('depenses.fournisseurs', ['fiche' => $f->id]))
        ->call('xml')->assertNoFileDownloaded()
        ->call('ouvrirCode', $rs->id)->set('rs_code', 'FAUX')->call('enregistrerCode')->assertHasErrors('rs_code')
        ->set('rs_code', 'RS1_000002')->call('enregistrerCode')->assertHasNoErrors();
    Livewire::withQueryParams(['fiche' => $f->id])->test(FournisseursIndex::class)->assertSet('ouvert', true)
        ->set('adresse', 'Tunis')->set('email', 'a@b.example')->set('telephone', '71')->set('personne', 'PP')->call('enregistrer')->assertHasNoErrors();
    Livewire::test(DeclarationTejIndex::class)->call('xml')->assertFileDownloaded('1234567X-2027-02-0.xml');

    Centre::current()->update(['matricule_fiscal' => null]);
    expect(fn () => $this->tej->preparer('2027-02'))->toThrow(DomainException::class, __('tej.errors.centre'));
});

it('ne déclare après un dépôt que les différences, en rectificative', function () {
    $modifiee = ($this->payee)();
    $annulee = ($this->payee)();
    $inchangee = ($this->payee)();
    Livewire::test(DeclarationTejIndex::class)->call('xml')->assertFileDownloaded('1234567X-2027-02-0.xml')
        ->call('ouvrirDepot')->set('deposeLe', '2027-03-11')->call('marquerDepose')->assertHasErrors('deposeLe')
        ->set('deposeLe', '2027-03-09')->call('marquerDepose')->assertHasNoErrors()->assertViewHas('statut', 'deposee');
    expect(fn () => $this->tej->preparer('2027-02'))->toThrow(DomainException::class, __('tej.errors.a_jour'));

    $this->fournisseur->update(['telephone' => '71 111 111']); // pas de rectificative pour un téléphone
    expect(array_map('count', $this->tej->mouvements($this->tej->certificats('2027-02'), DeclarationsTej::deposee('2027-02'))))->toBe(['ajouter' => 0, 'modifier' => 0, 'annuler' => 0]);

    $modifiee->update(['rs_code' => 'RS2_000001']);
    $this->service->supprimerPaiement($annulee);
    $ajoutee = ($this->payee)();
    $d = $this->tej->preparer('2027-02');
    $x = ($this->x)($d);
    expect($d->fichier)->toBe('1234567X-2027-02-1.xml')->and(FichierTej::erreurs($d->xml))->toBe([])
        ->and($d->mouvements)->toBe(['ajouter' => [$ajoutee->piece()], 'modifier' => [$modifiee->piece()], 'annuler' => [$annulee->piece()]])
        ->and((string) $x->AnnulerCertificats->Certificat->Ref_certif_chez_declarant)->toBe($annulee->piece())
        ->and($d->xml)->not->toContain($inchangee->piece())->and($d->nombre)->toBe(3);

    // Préparer de nouveau remplace le fichier non déposé ; déposé, il devient la référence.
    expect($this->tej->preparer('2027-02')->id)->toBe($d->id);
    $this->tej->marquerDeposee($d->fresh(), CarbonImmutable::today());
    expect(fn () => $this->tej->preparer('2027-02'))->toThrow(DomainException::class)
        ->and(fn () => $this->tej->annulerDepot(DeclarationTej::query()->oldest('id')->first()))->toThrow(DomainException::class);
    $this->tej->annulerDepot($d->fresh());
    expect(DeclarationsTej::deposee('2027-02')->acte)->toBe(0);
});

it('laisse les non-résidents hors du fichier', function () {
    ($this->payee)(['rs_code' => Tej::HORS_FICHIER]);
    expect(fn () => $this->tej->preparer('2027-02'))->toThrow(DomainException::class, __('tej.errors.vide'));
});

it('saisit la retenue dans la nouvelle dépense, payée ou non', function () {
    $form = fn () => Livewire::test(FormulaireDepense::class)->call('nouvelle')->set('categorie_id', (string) $this->categorie->id)->set('libelle', 'Loyer')
        ->set('base', 'ht')->set('lignes.0.taux', '1900')->set('lignes.0.montant', '1000');
    $form()->set('retenir', true)->call('enregistrer')->assertHasErrors(['fournisseur_id', 'rs_code', 'retenue']);

    // À payer : prévue, puis reprise au paiement.
    $form()->set('fournisseur_id', (string) $this->fournisseur->id)->set('retenir', true)->set('rs_code', 'RS1_000002')->assertSet('retenue', 'ttc:1000')
        ->assertSee('119,000')->assertSee(str_replace(' ', "\u{202F}", '1 071,000'), false)->call('enregistrer')->assertHasNoErrors();
    $d = Depense::query()->sole();
    expect($d->rs_code)->toBe('RS1_000002')->and($d->retenuePrevue()->millimes)->toBe(119_000)->and($d->statut)->toBe(StatutDepense::APayer);
    Livewire::test(FormulairePaiement::class)->call('ouvrir', $d->id)->assertSet('retenir', true)->assertSet('montant', '1071,000')
        ->set('retenir', false)->assertSet('montant', '1190,000')->set('retenir', true)->assertSet('montant', '1071,000')->call('payer')->assertHasNoErrors();
    expect($d->fresh()->statut)->toBe(StatutDepense::Payee)->and(DepensePaiement::query()->retenues()->sole()->rs_code)->toBe('RS1_000002')
        ->and($d->fresh()->retenuePrevue()->isZero())->toBeTrue();
    // Retenue opérée : modifier le libellé garde tout en l'état.
    Livewire::test(FormulaireDepense::class)->call('modifier', $d->id)->assertSet('retenueOperee', true)->set('libelle', 'Loyer mars')->call('enregistrer')->assertHasNoErrors();
    expect($d->fresh()->rs_taux)->toBe(1000);

    // Déjà payée : retenue et paiement d'un coup.
    $form()->set('fournisseur_id', (string) $this->fournisseur->id)->set('retenir', true)->set('rs_code', 'RS2_000002')->set('payee', true)->set('mode', 'virement')
        ->call('enregistrer')->assertHasNoErrors();
    $d = Depense::query()->latest('id')->first();
    expect($d->statut)->toBe(StatutDepense::Payee)->and($d->paiements->map(fn ($p) => $p->montant->millimes)->sort()->values()->all())->toBe([35_700, 1_154_300]);
});

it('reprend la retenue habituelle du fournisseur, aussi sur une récurrence et depuis le relevé', function () {
    Livewire::test(FournisseursIndex::class)->call('modifier', $this->fournisseur->id)->set('retenir', true)->set('rs_code', 'RS1_000002')->call('enregistrer')->assertHasNoErrors();
    Livewire::test(FormulaireDepense::class)->call('nouvelle', $this->fournisseur->id)->assertSet('retenir', true)->assertSet('retenue', 'ttc:1000');

    DepenseRecurrente::query()->create(['libelle' => 'Loyer', 'categorie_id' => $this->categorie->id, 'fournisseur_id' => $this->fournisseur->id, 'total_ht' => Money::ofMillimes(1_000_000),
        'tva' => Money::ofMillimes(190_000), 'tva_deductible' => true, 'jour' => 1, 'echeance_jours' => 5, 'prochain_mois' => '2027-03']);
    $this->service->preparer();
    $d = Depense::query()->sole();
    $this->service->confirmer($d);
    $debits = app(RapprochementDebits::class);
    $releve = ReleveImporte::query()->create(['fichier' => 'r.csv', 'format' => 'csv', 'lignes_lues' => 1]);
    $debits->importer($releve, [new LigneBrute(position: 1, date: CarbonImmutable::parse('2027-03-05'), libelle: 'VIR IMMOBILIERE', reference: null, compte: null, montant: Money::ofMillimes(1_071_000))]);
    $ligne = $releve->debits()->sole();
    expect($ligne->depense_id)->toBe($d->id)->and($ligne->raisons)->toContain('montant');
    $debits->valider($ligne);
    expect($d->fresh()->statut)->toBe(StatutDepense::Payee)->and(DepensePaiement::query()->retenues()->sole()->montant->millimes)->toBe(119_000);
});

it('exporte l’état Excel du mois', function () {
    ($this->payee)();
    ($this->payee)(['rs_taux' => 300, 'rs_code' => 'RS2_000002']);
    ($this->payee)([], null, '2027-01-31');
    [$detail, $synthese] = (new RetenuesTejExport($this->tej->certificats('2027-02')))->sheets();
    $lignes = (fn () => [$this->lignes, $this->totaux])->call($detail);
    expect($lignes[0])->toHaveCount(2)->and($lignes[1][14]->millimes)->toBe(154_700)->and((fn () => $this->lignes)->call($synthese))->toHaveCount(2);
    Livewire::test(DeclarationTejIndex::class)->call('excel')->assertFileDownloaded('retenues-source-2027-02.xlsx');
});

it('prépare le fichier au début du mois, prévient une fois, puis rappelle avant l’échéance', function () {
    Mail::fake();
    $this->artisan('citywork:tej')->assertSuccessful();
    Mail::assertNothingQueued();

    ($this->payee)();
    $this->artisan('citywork:tej')->assertSuccessful();
    $this->artisan('citywork:tej')->assertSuccessful();
    Mail::assertQueued(DeclarationTejMail::class, 1);
    expect(DeclarationsTej::preparee('2027-02')->acte)->toBe(0);
    expect((new DeclarationTejMail('2027-02', 1, 119_000))->render())->toContain('31/03/2027');

    $this->travelTo(CarbonImmutable::parse('2027-03-26 06:00'));
    $this->artisan('citywork:tej')->assertSuccessful();
    Mail::assertQueued(DeclarationTejMail::class, fn ($m) => $m->rappel);
    $this->tej->marquerDeposee(DeclarationsTej::preparee('2027-02'), CarbonImmutable::today());
    $this->artisan('citywork:tej')->assertSuccessful();
    Mail::assertQueued(DeclarationTejMail::class, 2);
});

it('réserve la déclaration aux droits sur les dépenses', function () {
    $this->actingAs(userWithRole(Role::Accueil))->get(route('depenses.tej'))->assertForbidden();
});
