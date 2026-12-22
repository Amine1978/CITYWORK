<?php

use App\Actions\Clients\SupprimerClient;
use App\Enums\Role;
use App\Livewire\Clients\ClientIndex;
use App\Livewire\Clients\ClientShow;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Formule;
use App\Models\Occupation;
use App\Services\ComptesClients;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(10, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->dom = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
    $this->bur = Formule::factory()->avecBureau()->create(['nom' => 'Bureau privé', 'prix' => 950_000]);
});

function nouveauClient(array $client = [], array $contrat = []): Testable
{
    $test = Livewire::test(ClientIndex::class)->call('create');
    foreach ($client + ['raison_sociale' => 'Atlas Conseil SARL', 'email' => 'contact@atlas.tn'] as $k => $v) {
        $test->set("form.$k", $v);
    }
    foreach ($contrat as $k => $v) {
        $test->set("contrat.$k", $v);
    }

    return $test->call('save');
}

it('propose le prochain compte libre de la série 411', function () {
    expect(app(ComptesClients::class)->suivant())->toBe('411001');

    Client::factory()->create(['compte_comptable' => '411007']);
    Client::factory()->create(['compte_comptable' => '4019']);
    expect(app(ComptesClients::class)->suivant())->toBe('411008');

    Client::factory()->create(['compte_comptable' => '411999']);
    expect(app(ComptesClients::class)->suivant())->toBe('4111000');
});

it('crée un client, son contrat de 12 mois et son compte comptable', function () {
    Client::factory()->create(['compte_comptable' => '411004']);

    nouveauClient(['identifiant_fiscal' => '1234567/A/M/000'], ['formule_id' => (string) $this->dom->id])
        ->assertHasNoErrors()
        ->assertRedirect();

    $client = Client::query()->where('raison_sociale', 'Atlas Conseil SARL')->sole();
    $contrat = $client->contrats()->sole();

    expect($client->compte_comptable)->toBe('411005')
        ->and($contrat->date_debut->toDateString())->toBe('2027-03-10')
        ->and($contrat->date_fin->toDateString())->toBe('2028-03-09')
        ->and($contrat->prix_mensuel)->toBeNull()
        ->and($contrat->prixMensuelEffectif()->millimes)->toBe(90_000);
});

it('chiffre le matricule fiscal ou la CIN au repos', function () {
    $client = Client::factory()->create(['identifiant_fiscal' => '09876543']);

    $brut = DB::table('clients')->where('id', $client->id)->value('identifiant_fiscal');
    expect($brut)->not->toContain('09876543')
        ->and($client->refresh()->identifiant_fiscal)->toBe('09876543');
});

it('refuse un compte comptable déjà attribué ou mal formé', function () {
    Client::factory()->create(['compte_comptable' => '411001']);

    nouveauClient(['compte_comptable' => '411001'], ['formule_id' => (string) $this->dom->id])
        ->assertHasErrors(['form.compte_comptable' => 'unique']);
    nouveauClient(['compte_comptable' => '41A'], ['formule_id' => (string) $this->dom->id])
        ->assertHasErrors(['form.compte_comptable' => 'regex']);
});

it('exige un bureau libre quand la formule en réserve un', function () {
    $b = Bureau::factory()->create(['intitule' => 'Bureau 1']);

    nouveauClient([], ['formule_id' => (string) $this->bur->id])
        ->assertHasErrors(['contrat.bureau_id']);

    nouveauClient([], ['formule_id' => (string) $this->bur->id, 'bureau_id' => (string) $b->id])
        ->assertHasNoErrors();

    $occupation = Occupation::query()->sole();
    expect($occupation->bureau_id)->toBe($b->id)
        ->and($occupation->contrat_id)->not->toBeNull()
        ->and($occupation->du->toDateString())->toBe('2027-03-10')
        ->and($occupation->au->toDateString())->toBe('2028-03-09');
});

it('accepte un contrat sans bureau quand aucun bureau n’est libre', function () {
    $b = Bureau::factory()->create();
    Occupation::factory()->create(['bureau_id' => $b->id, 'du' => '2027-01-01', 'au' => '2028-12-31']);

    nouveauClient([], ['formule_id' => (string) $this->bur->id])->assertHasNoErrors();
});

it('refuse un bureau déjà occupé en nommant l’occupant et ne crée rien', function () {
    $b = Bureau::factory()->create(['intitule' => 'Bureau 3']);
    $occupant = Client::factory()->create(['raison_sociale' => 'Nova Digital']);
    Occupation::factory()->create(['bureau_id' => $b->id, 'client_id' => $occupant->id, 'du' => '2027-06-01', 'au' => '2027-08-31']);

    // Le bureau n'est pas proposé, et une requête forgée est refusée avec un message précis.
    nouveauClient([], ['formule_id' => (string) $this->bur->id, 'bureau_id' => (string) $b->id])
        ->assertHasErrors(['contrat.bureau_id'])
        ->assertSee('Le bureau Bureau 3 est déjà réservé par Nova Digital du 01/06/2027 au 31/08/2027.');

    expect(Client::query()->where('raison_sociale', 'Atlas Conseil SARL')->exists())->toBeFalse();
});

it('modifie la fiche client', function () {
    $client = Client::factory()->create();

    Livewire::test(ClientShow::class, ['client' => $client])
        ->call('editClient')
        ->set('form.raison_sociale', 'Atlas Conseil & Associés')
        ->set('form.telephone', '+216 71 000 111')
        ->call('saveClient')
        ->assertHasNoErrors();

    expect($client->refresh()->raison_sociale)->toBe('Atlas Conseil & Associés');
});

it('supprime le prix négocié quand la formule change', function () {
    $contrat = Contrat::factory()->create(['formule_id' => $this->dom->id, 'prix_mensuel' => 80_000]);

    Livewire::test(ClientShow::class, ['client' => $contrat->client])
        ->call('editContrat', $contrat->id)
        ->assertSet('contrat.prix_mensuel', '80,000')
        ->set('contrat.formule_id', (string) Formule::factory()->create()->id)
        ->assertSet('contrat.prix_mensuel', '')
        ->assertSet('prixEfface', true)
        ->set('contrat.prix_mensuel', '70')
        ->call('saveContrat')
        ->assertHasNoErrors();

    // Même si un prix est ressaisi, changer de formule l'efface : la nouvelle formule s'applique.
    expect($contrat->refresh()->prix_mensuel)->toBeNull();
});

it('déplace la réservation quand le bureau ou la période du contrat change', function () {
    [$b1, $b2] = Bureau::factory()->count(2)->create();
    nouveauClient([], ['formule_id' => (string) $this->bur->id, 'bureau_id' => (string) $b1->id])->assertHasNoErrors();
    $contrat = Contrat::query()->sole();

    Livewire::test(ClientShow::class, ['client' => $contrat->client])
        ->call('editContrat', $contrat->id)
        ->set('contrat.bureau_id', (string) $b2->id)
        ->set('contrat.date_fin', '2027-12-31')
        ->call('saveContrat')
        ->assertHasNoErrors();

    $occupation = Occupation::query()->sole();
    expect($occupation->bureau_id)->toBe($b2->id)->and($occupation->au->toDateString())->toBe('2027-12-31');
});

it('supprime un client sans facture avec son courrier, ses réservations et ses contrats', function () {
    $contrat = Contrat::factory()->create();
    $client = $contrat->client;
    Courrier::factory()->count(2)->create(['client_id' => $client->id]);
    Occupation::factory()->create(['client_id' => $client->id, 'contrat_id' => $contrat->id]);

    Livewire::test(ClientShow::class, ['client' => $client])
        ->call('confirmDelete')
        ->assertSee('2 courriers')
        ->call('delete')
        ->assertRedirect(route('clients.index'));

    expect(Client::query()->count())->toBe(0)
        ->and(Courrier::query()->count())->toBe(0)
        ->and(Occupation::query()->count())->toBe(0)
        ->and(Contrat::query()->count())->toBe(0);
});

it('protège la suppression par l’action elle-même', function () {
    $client = Mockery::mock(Client::class)->makePartial();
    $client->shouldReceive('canBeDeleted')->andReturnFalse();
    $client->shouldReceive('documentsComptablesCount')->andReturn(2);

    expect(fn () => app(SupprimerClient::class)->handle($client))->toThrow(DomainException::class);
});

it('filtre les clients par état du contrat et par recherche', function () {
    $actif = Contrat::factory()->create(['date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    $bientot = Contrat::factory()->create(['date_debut' => '2026-04-01', 'date_fin' => '2027-03-25']);
    $expire = Contrat::factory()->create(['date_debut' => '2026-01-01', 'date_fin' => '2026-12-31']);

    Livewire::test(ClientIndex::class)
        ->set('etat', 'a_renouveler')
        ->assertSee($bientot->client->raison_sociale)->assertDontSee($actif->client->raison_sociale)
        ->set('etat', 'expire')
        ->assertSee($expire->client->raison_sociale)->assertDontSee($bientot->client->raison_sociale)
        ->set('etat', '')
        ->set('search', $actif->client->compte_comptable)
        ->assertSee($actif->client->raison_sociale)->assertDontSee($expire->client->raison_sociale);
});

it('laisse l’accueil consulter les clients sans les modifier', function () {
    $client = Client::factory()->create();
    $this->actingAs(userWithRole(Role::Accueil));

    $this->get(route('clients.index'))->assertOk();
    $this->get(route('clients.show', $client))->assertOk();
    Livewire::test(ClientIndex::class)->call('create')->assertForbidden();
    Livewire::test(ClientShow::class, ['client' => $client])->call('confirmDelete')->assertForbidden();
});
