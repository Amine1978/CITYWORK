<?php

use App\Actions\Facturation\ConvertirDevis;
use App\Actions\Facturation\CreerDevis;
use App\Actions\Facturation\FacturerAbonnements;
use App\Actions\Facturation\SupprimerDevis;
use App\Enums\EtatDevis;
use App\Enums\Periode;
use App\Enums\Role;
use App\Enums\StatutDevis;
use App\Enums\TypeFacture;
use App\Livewire\Devis\DevisIndex;
use App\Livewire\Devis\DevisShow;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Formule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->bureau = Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 950_000]);
    $this->salle = Formule::factory()->create(['nom' => 'Salle de réunion', 'prix' => 120_000, 'periode' => Periode::Jour]);
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);
});

function devisPour(Client $client, Formule $formule, int $quantite = 12, string $pu = '950'): Devis
{
    return app(CreerDevis::class)->handle($client, $formule, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2028-03-31'), $quantite, Money::parse($pu));
}

it('propose la quantité en mois, ou en jours pour une formule à la journée', function (string $du, string $au, int $mois) {
    expect(CreerDevis::quantite($this->bureau, CarbonImmutable::parse($du), CarbonImmutable::parse($au)))->toBe($mois);
})->with([
    'une année' => ['2027-04-01', '2028-03-31', 12],
    'un mois et demi' => ['2027-01-01', '2027-02-15', 2],
    'un mois et une semaine' => ['2027-01-01', '2027-02-07', 1],
    'quelques jours' => ['2027-01-01', '2027-01-05', 1],
    'du 31 janvier' => ['2027-01-31', '2027-04-30', 3],
]);

it('compte les jours pour une salle de réunion', function () {
    expect(CreerDevis::quantite($this->salle, CarbonImmutable::parse('2027-03-15'), CarbonImmutable::parse('2027-03-17')))->toBe(3)
        ->and(CreerDevis::tarif($this->salle))->toMatchArray(['unite' => 'jour'])
        ->and(CreerDevis::tarif($this->salle)['prix']->millimes)->toBe(120_000);
});

it('reprend le prix négocié du client pour sa formule', function () {
    Contrat::factory()->create(['client_id' => $this->client->id, 'formule_id' => $this->bureau->id, 'prix_mensuel' => 900_000]);

    expect(CreerDevis::tarif($this->bureau, $this->client->fresh())['prix']->millimes)->toBe(900_000)
        ->and(CreerDevis::tarif($this->bureau, Client::factory()->create())['prix']->millimes)->toBe(950_000);
});

it('crée un devis numéroté, valable 30 jours, avec TVA et timbre', function () {
    $d = devisPour($this->client, $this->bureau);

    expect($d->numero)->toBe('DV-2027-0001')
        ->and($d->valable_jusqu_au->toDateString())->toBe('2027-04-09')
        ->and($d->total_ht->millimes)->toBe(11_400_000)
        ->and($d->tva->millimes)->toBe(2_166_000)
        ->and($d->net->millimes)->toBe(13_567_000)
        ->and($d->etat())->toBe(EtatDevis::EnAttente)
        ->and($d->lignes()->first()->designation)->toBe('Bureau privé – Période : du 01/04/2027 au 31/03/2028');
});

it('crée un devis depuis le formulaire avec les valeurs proposées', function () {
    Livewire::test(DevisIndex::class)
        ->call('create')
        ->set('form.client_id', (string) $this->client->id)
        ->set('form.formule_id', (string) $this->salle->id)
        ->set('form.periode_du', '2027-03-20')
        ->set('form.periode_au', '2027-03-21')
        ->assertSet('form.quantite', '2')
        ->assertSet('form.unite', 'jour')
        ->assertSet('form.prix_unitaire', '120,000')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $d = Devis::query()->firstOrFail();
    expect($d->net->millimes)->toBe(286_600)
        ->and($d->lignes()->first()->unite)->toBe('jour');
});

it('ramène la période à une journée pour une formule à la journée', function () {
    Livewire::test(DevisIndex::class)
        ->call('create')
        ->assertSet('form.periode_au', '2028-03-09')
        ->set('form.formule_id', (string) $this->salle->id)
        ->assertSet('form.periode_au', '2027-03-10')
        ->assertSet('form.quantite', '1');
});

it('valide le formulaire de devis', function () {
    Livewire::test(DevisIndex::class)
        ->call('create')
        ->set('form.periode_du', '2027-03-20')
        ->set('form.periode_au', '2027-03-01')
        ->set('form.quantite', '0')
        ->call('save')
        ->assertHasErrors(['form.client_id', 'form.formule_id', 'form.periode_au', 'form.quantite', 'form.prix_unitaire']);
});

it('convertit un devis en facture une seule fois', function () {
    $d = devisPour($this->client, $this->bureau);
    $f = app(ConvertirDevis::class)->handle($d);

    expect($f->numero)->toBe('FA-2027-0001')
        ->and($f->type)->toBe(TypeFacture::Devis)
        ->and($f->devis_id)->toBe($d->id)
        ->and($f->net->millimes)->toBe($d->net->millimes)
        ->and($f->mois_actif)->toBeNull()
        ->and($f->lignes()->first()->quantite)->toBe(12)
        ->and($d->fresh()->statut)->toBe(StatutDevis::Converti)
        ->and($d->fresh()->etat())->toBe(EtatDevis::Converti);

    expect(fn () => app(ConvertirDevis::class)->handle($d->fresh()))->toThrow(DomainException::class);
    expect(Facture::query()->count())->toBe(1);
});

it('ne bloque pas la facture d’abonnement du mois', function () {
    Contrat::factory()->create(['client_id' => $this->client->id, 'formule_id' => $this->bureau->id]);
    app(ConvertirDevis::class)->handle(devisPour($this->client, $this->bureau));

    expect(app(FacturerAbonnements::class)->handle(CarbonImmutable::today())['creees'])->toHaveCount(1)
        ->and($this->client->factures()->count())->toBe(2);
});

it('affiche la référence du devis sur la facture', function () {
    $d = devisPour($this->client, $this->bureau);
    $f = app(ConvertirDevis::class)->handle($d);

    $this->get(route('factures.show', $f))->assertOk()->assertSee('Réf. devis')->assertSee('DV-2027-0001');
});

it('refuse de convertir un devis expiré', function () {
    $d = devisPour($this->client, $this->bureau);
    $this->travelTo(now()->addDays(31));

    expect($d->fresh()->etat())->toBe(EtatDevis::Expire)
        ->and(fn () => app(ConvertirDevis::class)->handle($d))->toThrow(DomainException::class);
});

it('supprime un devis non converti, jamais un devis converti', function () {
    $d1 = devisPour($this->client, $this->bureau);
    app(SupprimerDevis::class)->handle($d1);
    expect(Devis::query()->whereKey($d1->id)->exists())->toBeFalse();

    $d2 = devisPour($this->client, $this->bureau);
    app(ConvertirDevis::class)->handle($d2);
    expect(fn () => app(SupprimerDevis::class)->handle($d2->fresh()))->toThrow(DomainException::class);
});

it('convertit et supprime depuis la fiche devis', function () {
    $d = devisPour($this->client, $this->bureau);
    Livewire::test(DevisShow::class, ['devis' => $d])->call('convert')->assertRedirect(route('factures.show', Facture::query()->firstOrFail()));

    $d2 = devisPour($this->client, $this->bureau);
    Livewire::test(DevisShow::class, ['devis' => $d2])->call('delete')->assertRedirect(route('devis.index'));
    expect(Devis::query()->count())->toBe(1);
});

it('laisse le comptable consulter les devis sans les gérer', function () {
    $d = devisPour($this->client, $this->bureau);
    $this->actingAs(userWithRole(Role::Comptable));

    $this->get(route('devis.index'))->assertOk()->assertSee($d->numero)->assertDontSee('Nouveau devis');
    Livewire::test(DevisShow::class, ['devis' => $d])->call('convert')->assertForbidden();
    Livewire::test(DevisIndex::class)->call('create')->assertForbidden();
});

it('interdit de supprimer un client qui a un devis', function () {
    devisPour($this->client, $this->bureau);

    expect($this->client->canBeDeleted())->toBeFalse()
        ->and($this->client->documentsComptablesCount())->toBe(1);
});
