<?php

use App\Actions\Clients\SupprimerClient;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EmettreFacture;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Enums\TypeFacture;
use App\Exceptions\FactureImmuable;
use App\Exceptions\MoisDejaFactures;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Factures\FactureIndex;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Models\Formule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->action = app(FacturerAbonnements::class);
    $this->mars = CarbonImmutable::create(2027, 3, 1);
    $this->dom = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
});

function contratMars(Formule $formule, array $attrs = []): Contrat
{
    return Contrat::factory()->create($attrs + ['formule_id' => $formule->id, 'date_debut' => '2026-05-01', 'date_fin' => '2027-04-30']);
}

it('émet une facture par client au prix mensuel effectif, avec timbre et échéance à 15 jours', function () {
    $atlas = contratMars($this->dom, ['client_id' => Client::factory()->create(['raison_sociale' => 'Atlas'])->id]);
    // Nom fixe : la facturation suit l'ordre alphabétique des clients (Atlas d'abord).
    contratMars($this->dom, ['prix_mensuel' => 80_000, 'client_id' => Client::factory()->create(['raison_sociale' => 'Zitouna'])->id]);

    $res = $this->action->handle($this->mars);

    expect($res['creees'])->toHaveCount(2);
    $f = Facture::query()->where('client_id', $atlas->client_id)->firstOrFail();
    expect($f->numero)->toBe('FA-2027-0001')
        ->and($f->type)->toBe(TypeFacture::Abonnement)
        ->and($f->total_ht->millimes)->toBe(90_000)
        ->and($f->tva->millimes)->toBe(17_100)
        ->and($f->timbre->millimes)->toBe(1_000)
        ->and($f->net->millimes)->toBe(108_100)
        ->and($f->date->toDateString())->toBe('2027-03-10')
        ->and($f->echeance->toDateString())->toBe('2027-03-25')
        ->and($f->mois)->toBe('2027-03')
        ->and($f->statut)->toBe(StatutFacture::APayer)
        ->and($f->lignes()->first()->designation)->toBe('Domiciliation – 2027-03 – Période : du 01/03/2027 au 31/03/2027');

    expect(Facture::query()->where('total_ht', 80_000)->exists())->toBeTrue();
});

it('n’émet qu’une facture d’abonnement par client et par mois', function () {
    contratMars($this->dom);

    expect($this->action->handle($this->mars)['creees'])->toHaveCount(1)
        ->and($this->action->handle($this->mars)['creees'])->toHaveCount(0)
        ->and($this->action->aFacturer($this->mars))->toBeEmpty()
        ->and($this->action->dejaFactures($this->mars))->toBe(1)
        ->and(Facture::query()->count())->toBe(1);
});

it('protège l’unicité du mois au niveau de la base', function () {
    $c = contratMars($this->dom);
    $this->action->facturer($c, $this->mars);

    // Refus explicite avant l'émission, et l'index unique en dernier rempart.
    expect(fn () => $this->action->facturer($c, $this->mars))->toThrow(MoisDejaFactures::class)
        ->and(fn () => FactureMois::query()->create(['facture_id' => Facture::query()->value('id'), 'client_id' => $c->client_id, 'mois' => '2027-03', 'mois_actif' => '2027-03']))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(Facture::query()->count())->toBe(1)
        ->and(DB::table('document_sequences')->where('type', 'facture')->where('annee', 2027)->value('dernier_numero'))->toBe(1);
});

it('facture un autre mois séparément', function () {
    contratMars($this->dom);
    $this->action->handle($this->mars);

    expect($this->action->handle($this->mars->subMonth())['creees'])->toHaveCount(1)
        ->and(Facture::query()->pluck('mois')->sort()->values()->all())->toBe(['2027-02', '2027-03']);
});

it('ignore les contrats qui ne couvrent pas le mois et choisit le plus récent', function () {
    contratMars($this->dom, ['date_debut' => '2026-01-01', 'date_fin' => '2027-02-28']);
    contratMars($this->dom, ['date_debut' => '2027-04-01', 'date_fin' => '2028-03-31']);
    $client = Client::factory()->create();
    contratMars($this->dom, ['client_id' => $client->id, 'date_debut' => '2026-03-15', 'date_fin' => '2027-03-14', 'prix_mensuel' => 85_000]);
    $nouveau = contratMars($this->dom, ['client_id' => $client->id, 'date_debut' => '2027-03-15', 'date_fin' => '2028-03-14', 'prix_mensuel' => 89_250]);

    $res = $this->action->handle($this->mars);

    expect($res['creees'])->toHaveCount(1)
        ->and($res['creees']->first()->contrat_id)->toBe($nouveau->id)
        // Mars partagé : 85,000 × 14/31 (38,387) + 89,250 × 17/31 (48,944), une ligne par contrat.
        ->and($res['creees']->first()->lignes)->toHaveCount(2)
        ->and($res['creees']->first()->total_ht->millimes)->toBe(87_331);
});

it('ne compte pas les factures issues d’un devis', function () {
    $c = contratMars($this->dom);
    app(EmettreFacture::class)->handle($c->client, TypeFacture::Devis, [
        ['designation' => 'Salle de réunion', 'quantite' => 2, 'prix_unitaire' => Money::parse('120')],
    ]);

    expect($this->action->handle($this->mars)['creees'])->toHaveCount(1)
        ->and(Facture::query()->where('client_id', $c->client_id)->count())->toBe(2);
});

it('permet de refacturer le mois après une annulation par avoir', function () {
    $c = contratMars($this->dom);
    $f = $this->action->facturer($c, $this->mars);
    app(EmettreAvoir::class)->handle($f, 'Erreur de formule');

    $nouvelle = $this->action->facturer($c->fresh(), $this->mars);

    expect($nouvelle->numero)->toBe('FA-2027-0002')
        ->and($f->fresh()->statut)->toBe(StatutFacture::Annulee)
        ->and($f->fresh()->mois)->toBe('2027-03');
});

it('fige les coordonnées du client et du centre à l’émission', function () {
    Centre::current()->update(['nom' => 'CITYWORK', 'matricule_fiscal' => '1234567/A/M/000']);
    $client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'identifiant_fiscal' => '1456789/B/M/000', 'adresse' => 'Tunis']);
    $f = $this->action->facturer(contratMars($this->dom, ['client_id' => $client->id]), $this->mars);

    $client->update(['raison_sociale' => 'Atlas Group', 'adresse' => 'Sousse']);
    Centre::current()->update(['nom' => 'Autre nom']);
    $f->refresh();

    expect($f->client_snapshot['raison_sociale'])->toBe('Atlas Conseil')
        ->and($f->client_snapshot['identifiant_fiscal'])->toBe('1456789/B/M/000')
        ->and($f->client_snapshot['adresse'])->toBe('Tunis')
        ->and($f->centre_snapshot['nom'])->toBe('CITYWORK')
        // Le MF/CIN est chiffré au repos, y compris dans la copie.
        ->and(DB::table('factures')->value('client_snapshot'))->not->toContain('1456789');
});

it('reprend toutes les coordonnées du client lors de la facturation du mois', function () {
    $client = Client::factory()->create(['identifiant_fiscal' => '1456789/B/M/000', 'adresse' => '12 rue du Lac, Tunis', 'telephone' => '+216 71 000 111', 'email' => 'a@atlas.tn']);
    contratMars($this->dom, ['client_id' => $client->id]);

    $f = $this->action->handle($this->mars)['creees']->first();

    expect($f->client_snapshot)->toMatchArray([
        'identifiant_fiscal' => '1456789/B/M/000',
        'adresse' => '12 rue du Lac, Tunis',
        'telephone' => '+216 71 000 111',
        'email' => 'a@atlas.tn',
    ]);
    $this->get(route('factures.show', $f))->assertSee('MF/CIN : 1456789/B/M/000')->assertSee('12 rue du Lac, Tunis');
});

it('rend une facture émise immuable', function () {
    $f = factureAbonnement();
    $ligne = $f->lignes()->first();

    expect(fn () => $f->update(['total_ht' => 1]))->toThrow(FactureImmuable::class)
        ->and(fn () => $f->fresh()->update(['date' => '2027-01-01']))->toThrow(FactureImmuable::class)
        ->and(fn () => $f->fresh()->delete())->toThrow(FactureImmuable::class)
        ->and(fn () => $ligne->update(['montant' => 1]))->toThrow(FactureImmuable::class)
        ->and(fn () => $ligne->delete())->toThrow(FactureImmuable::class);

    expect($f->fresh()->total_ht->millimes)->toBe(90_000);
});

it('facture tous les abonnements depuis la liste', function () {
    contratMars($this->dom);
    contratMars($this->dom);

    Livewire::test(FactureIndex::class)
        ->call('openBill')
        ->assertSet('mois', '2027-03')
        ->assertSee('2 abonnements à facturer')
        ->call('bill')
        ->assertDispatched('toast')
        ->assertSet('showBillModal', false);

    expect(Facture::query()->count())->toBe(2);
});

it('refuse un mois hors de la plage autorisée', function () {
    contratMars($this->dom);

    Livewire::test(FactureIndex::class)->call('openBill')->set('mois', '2025-01')->call('bill')->assertHasErrors('mois');
    expect(Facture::query()->count())->toBe(0);
});

it('facture un client depuis sa fiche', function () {
    $c = contratMars($this->dom);

    Livewire::test(ClientShow::class, ['client' => $c->client])
        ->call('confirmBill')->assertSet('showBillModal', true)
        ->call('bill')->assertRedirect();

    expect($c->client->factures()->count())->toBe(1);

    Livewire::test(ClientShow::class, ['client' => $c->client->fresh()])
        ->call('confirmBill')->assertSet('showBillModal', false)->assertDispatched('toast');
});

it('réserve la facturation à l’administrateur', function () {
    contratMars($this->dom);
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(FactureIndex::class)->call('openBill')->assertForbidden();
    expect(Facture::query()->count())->toBe(0);
});

it('interdit de supprimer un client qui a des factures', function () {
    $f = factureAbonnement();
    $client = $f->client;

    expect($client->canBeDeleted())->toBeFalse()
        ->and(fn () => app(SupprimerClient::class)->handle($client))->toThrow(DomainException::class);
    expect(Client::query()->whereKey($client->id)->exists())->toBeTrue();
});
