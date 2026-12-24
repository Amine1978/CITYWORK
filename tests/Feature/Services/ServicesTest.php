<?php

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\TypeFacture;
use App\Livewire\Services\ServiceIndex;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\Formule;
use App\Models\Service;
use App\Models\User;
use App\Services\Consommations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-20 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);
    $formule = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
    $this->contrat = Contrat::factory()->create(['client_id' => $this->client->id, 'formule_id' => $formule->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    $this->impression = Service::query()->create(['nom' => 'Impression couleur', 'unite' => 'page', 'prix_unitaire' => Money::parse('1')]);
    $this->cafe = Service::query()->create(['nom' => 'Pause café', 'unite' => 'personne', 'prix_unitaire' => Money::parse('4,500')]);
    $this->conso = fn (Service $s, int $q, string $date, ?Client $c = null) => app(Consommations::class)->enregistrer([
        'client_id' => ($c ?? $this->client)->id, 'service_id' => $s->id, 'date' => $date, 'quantite' => $q,
    ]);
});

it('ajoute les consommations en attente à la pièce d’abonnement, une ligne par service', function () {
    ($this->conso)($this->impression, 10, '2027-03-02');
    ($this->conso)($this->impression, 5, '2027-03-12');
    ($this->conso)($this->cafe, 6, '2027-03-15');
    // Consommation datée de demain : pas encore facturée.
    ($this->conso)($this->cafe, 2, '2027-03-21');

    $facture = app(FacturerAbonnements::class)->facturer($this->contrat, CarbonImmutable::parse('2027-03-01'));

    $lignes = $facture->lignes()->orderBy('position')->get();
    expect($lignes)->toHaveCount(3)
        ->and($lignes[1]->designation)->toBe('Impression couleur – du 02/03/2027 au 12/03/2027')
        ->and($lignes[1]->quantite)->toBe(15)
        ->and($lignes[1]->unite)->toBe('page')
        ->and($lignes[2]->designation)->toBe('Pause café – le 15/03/2027')
        ->and($lignes[2]->montant->millimes)->toBe(27_000)
        // 90 + 15 + 27 = 132 HT ; TVA 19 % = 25,080 ; timbre 1 ; net 158,080
        ->and($facture->total_ht->millimes)->toBe(132_000)
        ->and($facture->tva->millimes)->toBe(25_080)
        ->and($facture->net->millimes)->toBe(158_080);
    expect(Consommation::query()->where('facture_id', $facture->id)->count())->toBe(3)
        ->and(Consommation::query()->aFacturer()->count())->toBe(1);
});

it('facture les consommations seules, puis les libère si la pièce est annulée', function () {
    ($this->conso)($this->cafe, 4, '2027-03-10');
    $autre = Client::factory()->create();
    ($this->conso)($this->cafe, 1, '2027-03-10', $autre);

    $memoire = app(Consommations::class)->facturer($this->client);
    expect($memoire->type)->toBe(TypeFacture::Services)
        ->and($memoire->total_ht->millimes)->toBe(18_000)
        ->and($memoire->lignes)->toHaveCount(1)
        ->and(Consommation::query()->aFacturer()->pluck('client_id')->all())->toBe([$autre->id]);

    // Facturer à nouveau : plus rien en attente pour ce client.
    expect(fn () => app(Consommations::class)->facturer($this->client))->toThrow(DomainException::class);

    $estMemoire = $memoire->estMemoire();
    $estMemoire
        ? app(AnnulerMemoire::class)->handle($memoire, 'Erreur')
        : app(EmettreAvoir::class)->handle($memoire, 'Erreur');
    expect(Consommation::query()->aFacturer()->where('client_id', $this->client->id)->count())->toBe(1);
});

it('fige libellé et prix à la saisie et bloque une consommation facturée', function () {
    $c = ($this->conso)($this->impression, 2, '2027-03-10');
    $this->impression->update(['prix_unitaire' => Money::parse('2'), 'nom' => 'Impression couleur A4']);
    expect($c->fresh()->prix_unitaire->millimes)->toBe(1_000)->and($c->fresh()->designation)->toBe('Impression couleur');

    app(Consommations::class)->facturer($this->client);
    $c = $c->fresh();
    expect(auth()->user()->can('update', $c))->toBeFalse()
        ->and(fn () => app(Consommations::class)->enregistrer(['client_id' => $this->client->id, 'service_id' => $this->cafe->id, 'date' => '2027-03-10', 'quantite' => 1], $c))
        ->toThrow(DomainException::class);
});

it('refuse un service désactivé et la suppression d’un service consommé', function () {
    $this->cafe->update(['actif' => false]);
    expect(fn () => ($this->conso)($this->cafe, 1, '2027-03-10'))->toThrow(DomainException::class);

    ($this->conso)($this->impression, 1, '2027-03-10');
    expect(auth()->user()->can('delete', $this->impression))->toBeFalse()
        ->and(auth()->user()->can('delete', $this->cafe))->toBeTrue();
});

it('saisit, modifie, supprime et facture depuis la page Services', function () {
    Livewire::test(ServiceIndex::class)
        ->call('nouvelleConso')
        ->set('client_id', (string) $this->client->id)
        ->set('service_id', (string) $this->cafe->id)
        ->assertSet('prix', '4,500')
        ->set('quantite', '3')
        ->assertSee('13,500')
        ->call('enregistrerConso')
        ->assertHasNoErrors()
        ->assertSee('Atlas Conseil')
        ->assertSee(__('services.invoice_now'));

    $c = Consommation::query()->firstOrFail();
    expect($c->quantite)->toBe(3)->and($c->prix_unitaire->millimes)->toBe(4_500);

    Livewire::test(ServiceIndex::class)
        ->call('modifierConso', $c->id)->set('quantite', '4')->call('enregistrerConso')->assertHasNoErrors()
        ->call('confirmerFacturation', $this->client->id)
        ->call('facturer');
    expect($c->fresh()->facture_id)->not->toBeNull()
        ->and($c->fresh()->facture->total_ht->millimes)->toBe(18_000);

    $d = ($this->conso)($this->impression, 1, '2027-03-11');
    Livewire::test(ServiceIndex::class)->call('confirmerSuppression', $d->id)->call('supprimer');
    expect(Consommation::query()->find($d->id))->toBeNull();
});

it('gère le catalogue : création, unicité, désactivation', function () {
    Livewire::test(ServiceIndex::class, ['onglet' => 'catalogue'])
        ->call('nouveauService')
        ->set('nom', 'Pause café')->set('unite', 'tasse')->set('prixService', '3')
        ->call('enregistrerService')->assertHasErrors('nom')
        ->set('nom', 'Thé')->call('enregistrerService')->assertHasNoErrors()
        ->call('basculerActif', $this->cafe->id);

    expect(Service::query()->where('nom', 'Thé')->value('unite'))->toBe('tasse')
        ->and($this->cafe->fresh()->actif)->toBeFalse();
});

it('donne la saisie à l’accueil, sans facturation ni catalogue', function () {
    $accueil = userWithRole(Role::Accueil);
    expect($accueil->can(Permission::ConsommationsSaisir->value))->toBeTrue()
        ->and($accueil->can('facturer', Consommation::class))->toBeFalse()
        ->and($accueil->can('create', Service::class))->toBeFalse();
    $this->actingAs($accueil)->get(route('services.index'))->assertOk()->assertDontSee(__('services.invoice_now'));

    $comptable = userWithRole(Role::Comptable);
    expect($comptable->can('create', Consommation::class))->toBeFalse();
    $this->actingAs($comptable)->get(route('services.index'))->assertOk();

    $portail = User::factory()->create(['client_id' => $this->client->id]);
    $portail->assignRole(Role::Client->value);
    $this->actingAs($portail)->get(route('services.index'))->assertRedirect();
});
