<?php

use App\Actions\Contrats\RenouvelerContrat;
use App\Enums\Role;
use App\Enums\StatutContrat;
use App\Livewire\Contrats\ContratIndex;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Formule;
use App\Models\Occupation;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->action = app(RenouvelerContrat::class);
});

function contratDe(Formule $formule, string $debut, string $fin, array $attrs = []): Contrat
{
    return Contrat::factory()->create(['formule_id' => $formule->id, 'date_debut' => $debut, 'date_fin' => $fin] + $attrs);
}

it('applique la majoration de façon cumulative d’une année sur l’autre', function () {
    $f = Formule::factory()->majoration(500)->create(['prix' => 1_000_000]);
    $c1 = contratDe($f, '2026-04-01', '2027-03-31');

    $c2 = $this->action->handle($c1)->contrat;
    $c3 = $this->action->handle($c2)->contrat;

    expect($c2->prix_mensuel->millimes)->toBe(1_050_000)
        ->and($c3->prix_mensuel->millimes)->toBe(1_102_500)
        ->and($c1->refresh()->statut)->toBe(StatutContrat::Renouvele)
        ->and($c3->precedent_id)->toBe($c2->id);
});

it('arrondit la majoration au millime demi-supérieur', function () {
    $f = Formule::factory()->majoration(250)->create(['prix' => 333_333]);

    // 333,333 × 1,025 = 341,666325 → 341,666
    expect($this->action->handle(contratDe($f, '2026-04-01', '2027-03-31'))->contrat->prix_mensuel->millimes)->toBe(341_666);

    $f2 = Formule::factory()->majoration(500)->create(['prix' => 90_010]);
    // 90,010 × 1,05 = 94,5105 → 94,511
    expect($this->action->handle(contratDe($f2, '2026-04-01', '2027-03-31'))->contrat->prix_mensuel->millimes)->toBe(94_511);
});

it('démarre le lendemain de la fin du contrat en cours, pour 12 mois', function () {
    $c = contratDe(Formule::factory()->create(), '2026-04-01', '2027-03-31');
    $n = $this->action->handle($c)->contrat;

    expect($n->date_debut->toDateString())->toBe('2027-04-01')
        ->and($n->date_fin->toDateString())->toBe('2028-03-31');
});

it('démarre aujourd’hui si le contrat a expiré', function () {
    $c = contratDe(Formule::factory()->create(), '2026-01-01', '2026-12-31');
    $n = $this->action->handle($c)->contrat;

    expect($n->date_debut->toDateString())->toBe('2027-03-10')
        ->and($n->date_fin->toDateString())->toBe('2028-03-09');
});

it('conserve le prix négocié sans majoration, et le prix de la formule sinon', function () {
    $f = Formule::factory()->create(['prix' => 250_000]);

    expect($this->action->handle(contratDe($f, '2026-04-01', '2027-03-31', ['prix_mensuel' => 200_000]))->contrat->prix_mensuel->millimes)->toBe(200_000)
        ->and($this->action->handle(contratDe($f, '2026-04-01', '2027-03-31'))->contrat->prix_mensuel)->toBeNull();
});

it('réserve le même bureau pour la nouvelle période', function () {
    $f = Formule::factory()->avecBureau()->create();
    $b = Bureau::factory()->create();
    $c = contratDe($f, '2026-04-01', '2027-03-31', ['bureau_id' => $b->id]);
    app(Reservations::class)->reserver($b, $c->client, $c->date_debut, $c->date_fin, $c);

    $r = $this->action->handle($c);

    expect($r->avertissement)->toBeNull()
        ->and($r->contrat->bureau_id)->toBe($b->id)
        ->and($r->contrat->occupation->du->toDateString())->toBe('2027-04-01')
        ->and($r->contrat->occupation->au->toDateString())->toBe('2028-03-31');
});

it('renouvelle quand même en nommant le client qui occupe le bureau', function () {
    $f = Formule::factory()->avecBureau()->create();
    $b = Bureau::factory()->create(['intitule' => 'Bureau 4']);
    $c = contratDe($f, '2026-04-01', '2027-03-31', ['bureau_id' => $b->id]);
    app(Reservations::class)->reserver($b, $c->client, $c->date_debut, $c->date_fin, $c);
    app(Reservations::class)->reserver($b, Client::factory()->create(['raison_sociale' => 'Lac Ventures']), CarbonImmutable::parse('2027-05-01'), CarbonImmutable::parse('2027-10-31'));

    $r = $this->action->handle($c);

    expect($r->avertissement)->toContain('Lac Ventures')->toContain('01/05/2027')
        ->and($r->contrat->bureau_id)->toBeNull()
        ->and($c->refresh()->statut)->toBe(StatutContrat::Renouvele)
        ->and(Occupation::query()->whereNotNull('contrat_id')->count())->toBe(1);
});

it('ne renouvelle pas deux fois le même contrat', function () {
    $c = contratDe(Formule::factory()->create(), '2026-04-01', '2027-03-31');
    $this->action->handle($c);

    expect(fn () => $this->action->handle($c->refresh()))->toThrow(DomainException::class);
});

it('renouvelle depuis la liste des contrats après confirmation', function () {
    $f = Formule::factory()->majoration(500)->create(['prix' => 90_000]);
    $c = contratDe($f, '2026-04-01', '2027-03-31');

    Livewire::test(ContratIndex::class)
        ->set('vue', 'a_renouveler')
        ->assertSee($c->client->raison_sociale)
        ->call('confirmRenew', $c->id)
        ->assertSet('showRenewModal', true)
        ->assertSee('du 01/04/2027 au 31/03/2028')
        ->call('renew')
        ->assertDispatched('toast');

    expect(Contrat::query()->where('precedent_id', $c->id)->sole()->prix_mensuel->millimes)->toBe(94_500);
});

it('classe les contrats par état', function () {
    $f = Formule::factory()->create();
    $actif = contratDe($f, '2027-01-01', '2027-12-31');
    $expire = contratDe($f, '2026-01-01', '2026-12-31');
    $avenir = contratDe($f, '2027-04-01', '2028-03-31');

    expect($actif->etat()->value)->toBe('actif')
        ->and($expire->etat()->value)->toBe('expire')
        ->and($expire->etatLabel())->toBe('Expiré depuis 69 j')
        ->and($avenir->etat()->value)->toBe('a_venir')
        ->and(contratDe($f, '2026-04-01', '2027-03-11')->etatLabel())->toBe('Expire demain');

    Livewire::test(ContratIndex::class)
        ->assertSee($actif->client->raison_sociale)->assertDontSee($expire->client->raison_sociale)
        ->set('vue', 'expires')->assertSee($expire->client->raison_sociale)
        ->set('vue', 'a_venir')->assertSee($avenir->client->raison_sociale);
});

it('interdit le renouvellement à l’accueil et au comptable', function (Role $role) {
    $c = contratDe(Formule::factory()->create(), '2026-04-01', '2027-03-31');
    $this->actingAs(userWithRole($role));

    if ($role === Role::Accueil) {
        $this->get(route('contrats.index'))->assertForbidden();
    } else {
        Livewire::test(ContratIndex::class)->call('confirmRenew', $c->id)->assertForbidden();
    }
})->with([Role::Accueil, Role::Comptable]);
