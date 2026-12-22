<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Livewire\Audit\AuditIndex;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Occupation;
use App\Services\TableauDeBord;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->admin = userWithRole(Role::Admin);
});

it('liste et filtre le journal d’audit avec le détail des changements', function () {
    $this->actingAs($this->admin);
    $client = Client::factory()->create(['raison_sociale' => 'Avant SARL']);
    $client->update(['raison_sociale' => 'Après SARL']);
    activity('securite')->log('Connexion réussie');

    $maj = Activity::query()->where('event', 'updated')->latest('id')->sole();

    Livewire::test(AuditIndex::class)
        ->assertSee('Connexion réussie')
        ->set('journal', 'securite')
        ->assertSee('Connexion réussie')
        ->assertDontSee('Après SARL')
        ->set('journal', '')
        ->set('auteur', 'systeme')
        ->assertDontSee('Après SARL')
        ->set('auteur', (string) $this->admin->id)
        ->assertSee('Après SARL')
        ->call('voir', $maj->id)
        ->assertSet('showDetail', true)
        ->assertSee('raison_sociale')
        ->assertSee('Avant SARL')
        ->set('du', '2027-03-11')
        ->assertSee('Aucune action ne correspond');
});

it('réserve le journal d’audit à l’admin', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('audit.index'))->assertForbidden();
    $this->actingAs($this->admin);
    $this->get(route('audit.index'))->assertOk()->assertSee('Journal d’audit');
});

it('calcule facturation, encaissements par mode et occupation sur 12 mois', function () {
    $this->actingAs($this->admin);
    $facture = factureAbonnement(90_000); // TTC 107,100 en mars 2027
    app(EnregistrerReglement::class)->handle($facture, ['date' => today(), 'mode' => ModeReglement::Cheque, 'montant' => Money::parse('60'), 'numero' => '77', 'banque' => 'STB']);
    app(EnregistrerReglement::class)->handle($facture, ['date' => today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('20')]);

    $tdb = app(TableauDeBord::class);
    $f = $tdb->facturation();
    expect($f['categories'])->toHaveCount(12)
        ->and(end($f['facture']))->toBe(107_100)
        ->and(end($f['encaisse']))->toBe(80_000)
        ->and(array_sum($f['facture']))->toBe(107_100)
        ->and($tdb->parMode(today()->startOfMonth(), today()))->toBe(['Espèces' => 20_000, 'Chèque' => 60_000]);

    // 2 bureaux, l'un occupé du 1er au 31 mars (31 jours sur 62) → 50 %, et du 16 au 28 février (13/56) → 23,2 %.
    Bureau::query()->delete();
    $b = Bureau::factory()->create();
    Bureau::factory()->create();
    $client = Client::factory()->create();
    Occupation::query()->create(['bureau_id' => $b->id, 'client_id' => $client->id, 'du' => '2027-03-01', 'au' => '2027-03-31']);
    Occupation::query()->create(['bureau_id' => $b->id, 'client_id' => $client->id, 'du' => '2027-02-16', 'au' => '2027-02-28']);
    $o = $tdb->occupation();
    expect(array_slice($o['taux'], -2))->toBe([23.2, 50.0])->and($o['taux'][0])->toBe(0.0);
});

it('affiche les graphiques du tableau de bord selon les droits', function () {
    factureAbonnement(90_000);
    $this->actingAs($this->admin);
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Facturation mensuelle')->assertSee('Encaissements par mode')->assertSee('Taux d’occupation');

    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('dashboard'))->assertOk()
        ->assertDontSee('Facturation mensuelle')->assertDontSee('Encaissements par mode')->assertSee('Taux d’occupation');
});
