<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Livewire\Centre\EditCentre;
use App\Livewire\Dashboard;
use App\Livewire\Factures\FactureShow;
use App\Livewire\Tresorerie\RetenuesIndex;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Reglement;
use App\Services\Comptabilite\Ecritures;
use App\Services\Tresorerie;
use App\Support\Money;
use App\Support\RetenueSource;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    // 950,000 HT ; TVA 180,500 ; timbre 1,000 ; net 1 131,500.
    $this->facture = factureAbonnement(950_000, ['client_id' => Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'compte_comptable' => '411001'])->id]);
});

it('calcule la retenue sur le TTC hors timbre ou sur la TVA, arrondie au millime', function () {
    expect(RetenueSource::montant($this->facture, 150, RetenueSource::TTC)->millimes)->toBe(16_958) // 1 130,500 × 1,5 % = 16,9575
        ->and(RetenueSource::montant($this->facture, 2500, RetenueSource::TVA)->millimes)->toBe(45_125)
        ->and(RetenueSource::parseTaux('1,5'))->toBe(150)
        ->and(RetenueSource::parseTaux('abc'))->toBeNull()
        ->and(RetenueSource::options())->toHaveKey('ttc:150')
        ->and(RetenueSource::options()['tva:2500'])->toBe('25 % de la TVA');
});

it('saisit une retenue depuis la facture : taux proposé, montant modifiable, certificat à recevoir', function () {
    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->call('openPayment')
        ->set('reglement.mode', 'retenue')
        ->assertSet('reglement.retenue', 'ttc:100')
        ->assertSet('reglement.montant', '11,305')
        ->set('reglement.retenue', 'ttc:150')
        ->assertSet('reglement.montant', '16,958')
        ->assertSee('Taux de la retenue')
        ->call('savePayment')
        ->assertHasNoErrors();

    $r = Reglement::query()->sole();
    expect($r->mode)->toBe(ModeReglement::RetenueSource)
        ->and($r->rs_taux)->toBe(150)->and($r->rs_base)->toBe('ttc')
        ->and($r->certificat_recu_le)->toBeNull()
        ->and($r->tauxRetenueLabel())->toBe('1,5 % du TTC')
        ->and($this->facture->fresh()->statut)->toBe(StatutFacture::Partiel);

    // Retour à un autre mode : le montant revient au reste à payer.
    Livewire::test(FactureShow::class, ['facture' => $this->facture->fresh()])
        ->call('openPayment')->set('reglement.mode', 'retenue')->set('reglement.mode', 'virement')
        ->assertSet('reglement.retenue', '')->assertSet('reglement.montant', '1114,542');
});

it('un n° de certificat saisi vaut réception ; sinon il est suivi jusqu’à « Certificat reçu »', function () {
    $regler = app(EnregistrerReglement::class);
    $avec = $regler->handle($this->facture, ['date' => '2027-03-05', 'mode' => ModeReglement::RetenueSource, 'montant' => Money::parse('10'), 'numero' => 'RS-77', 'banque' => 'BIAT']);
    $sans = $regler->handle($this->facture, ['date' => '2027-03-06', 'mode' => ModeReglement::RetenueSource, 'montant' => Money::parse('5'), 'rs_taux' => 150, 'rs_base' => 'ttc']);
    expect($avec->certificat_recu_le?->toDateString())->toBe('2027-03-05')->and($avec->banque)->toBeNull()
        ->and(app(Tresorerie::class)->certificatsARecevoir()['nombre'])->toBe(1);

    Livewire::test(RetenuesIndex::class)
        ->assertSee($this->facture->numero)->assertSee('Certificat à recevoir')
        ->call('ouvrirRecu', $sans->id)
        ->call('marquerRecu')->assertHasErrors(['numero'])
        ->set('numero', 'RS-78')
        ->call('marquerRecu')->assertHasNoErrors()
        ->assertDispatched('toast');
    expect($sans->fresh()->numero)->toBe('RS-78')
        ->and($sans->fresh()->certificat_recu_le?->toDateString())->toBe('2027-03-10')
        ->and(app(Tresorerie::class)->certificatsARecevoir()['nombre'])->toBe(0);

    Livewire::test(Dashboard::class)->assertSee('Certificats de retenue à recevoir');
});

it('passe la retenue en opérations diverses au compte État, hors effets à encaisser', function () {
    $r = app(EnregistrerReglement::class)->handle($this->facture, ['date' => '2027-03-11', 'mode' => ModeReglement::RetenueSource, 'montant' => Money::parse('16,958'), 'rs_taux' => 150, 'rs_base' => 'ttc']);
    $e = app(Ecritures::class)->periode(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'));
    $piece = 'RG-'.str_pad((string) $r->id, 6, '0', STR_PAD_LEFT);

    expect($e->where('piece', $piece)->mapWithKeys(fn ($l) => [$l['journal'].':'.$l['compte'] => [$l['debit'], $l['credit']]])->all())
        ->toBe(['OD:4353' => [16_958, 0], 'OD:411001' => [0, 16_958]])
        ->and(Reglement::query()->aEncaisser()->count())->toBe(0)
        ->and(app(Tresorerie::class)->parMode(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'))
            ->firstWhere('mode', ModeReglement::RetenueSource)['montant']->millimes)->toBe(16_958);
});

it('règle les taux proposés dans la fiche du centre', function () {
    Livewire::test(EditCentre::class)
        ->assertSet('form.retenues_ttc', '1 ; 1,5 ; 3 ; 10 ; 15')
        ->set('form.retenues_ttc', '3 ; 1,5 ; 3')
        ->set('form.retenues_tva', '25 ; 100')
        ->call('save')->assertHasNoErrors()
        ->set('form.retenues_ttc', '1,5 ; douze')
        ->call('save')->assertHasErrors(['form.retenues_ttc']);

    expect(Centre::current()->fresh()->tauxRetenues())->toBe(['ttc' => [150, 300], 'tva' => [2500, 10000]]);
});

it('réserve le suivi des certificats au personnel autorisé', function () {
    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('retenues.index'))->assertForbidden();
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('retenues.index'))->assertOk();
});
