<?php

use App\Enums\Role;
use App\Livewire\Dashboard;
use App\Livewire\Demandes\DemandeIndex;
use App\Livewire\Demandes\DemandeShow;
use App\Livewire\Portal\PortalDemandes;
use App\Livewire\Portal\PortalDemandeShow;
use App\Mail\DemandeMail;
use App\Mail\NouvelleDemandeMail;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Demande;
use App\Models\DemandeCategorie;
use App\Models\Service;
use App\Models\User;
use App\Services\Demandes;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'Africa/Tunis'));
    Mail::fake();
    Centre::current()->update(['email' => 'contact@citywork.tn']);
    $this->accueil = userWithRole(Role::Accueil);
    $this->client = Client::factory()->create(['raison_sociale' => 'Alpha Conseil', 'email' => 'alpha@example.tn']);
    $this->wifi = DemandeCategorie::query()->where('nom', 'like', 'Internet%')->firstOrFail();
    $this->badge = DemandeCategorie::query()->where('nom', 'like', 'Badge%')->firstOrFail();
});

function portailDe(Client $client): User
{
    return userWithRole(Role::Client, ['client_id' => $client->id]);
}

it('crée une demande depuis le portail avec le délai de sa catégorie et prévient le centre', function () {
    $portail = portailDe($this->client);

    Livewire::actingAs($portail)->test(PortalDemandes::class)
        ->set('categorie_id', (string) $this->wifi->id)->set('titre', 'Wi-Fi coupé')->set('lieu', 'Bureau 3')
        ->set('description', 'Plus de connexion depuis ce matin.')->call('envoyer')->assertHasNoErrors();

    $d = Demande::query()->sole();
    expect($d->client_id)->toBe($this->client->id)->and($d->origine)->toBe('portail')
        ->and($d->priorite)->toBe('urgente')->and($d->statut)->toBe('nouvelle')
        ->and($d->echeance->equalTo(now()->addHours(4)))->toBeTrue()
        ->and($d->reference())->toBe('DM-2027-'.str_pad((string) $d->id, 4, '0', STR_PAD_LEFT));
    Mail::assertQueued(DemandeMail::class, fn ($m) => $m->type === 'recue' && $m->hasTo('alpha@example.tn'));
    Mail::assertQueued(NouvelleDemandeMail::class, fn ($m) => $m->type === 'nouvelle' && $m->hasTo('contact@citywork.tn'));
});

it('saisie par l’accueil : priorité modifiable, pas d’alerte au centre', function () {
    Livewire::actingAs($this->accueil)->test(DemandeIndex::class)
        ->call('nouvelle')->set('client_id', (string) $this->client->id)->set('categorie_id', (string) $this->badge->id)
        ->set('titre', 'Badge perdu')->set('description', 'Badge de M. Ben Ali perdu.')->set('prioriteChoisie', 'urgente')
        ->call('enregistrer')->assertHasNoErrors();

    $d = Demande::query()->sole();
    expect($d->origine)->toBe('accueil')->and($d->priorite)->toBe('urgente')
        ->and($d->echeance->equalTo(now()->addHours($this->badge->delai_heures)))->toBeTrue();
    Mail::assertQueued(DemandeMail::class, fn ($m) => $m->type === 'recue');
    Mail::assertNotQueued(NouvelleDemandeMail::class);
});

it('suit le cycle : prise en charge, réponse, note interne, attente du client, retour du client', function () {
    $this->actingAs($this->accueil);
    $d = app(Demandes::class)->creer($this->client, $this->badge, 'Badge perdu', 'Badge perdu hier.', null, 'portail');
    Mail::fake();

    Livewire::actingAs($this->accueil)->test(DemandeShow::class, ['demande' => $d])
        ->call('prendreEnCharge')->assertHasNoErrors()
        ->set('reponse', 'Vérification interne du registre.')->set('interne', true)->call('repondre')
        ->set('reponse', 'Quel est le nom du collaborateur ?')->set('attenteClient', true)->call('repondre');

    $d->refresh();
    expect($d->statut)->toBe('attente')->and($d->assignee_id)->toBe($this->accueil->id)->and($d->prise_en_charge_le)->not->toBeNull()
        ->and($d->messages()->where('interne', true)->count())->toBe(1);
    Mail::assertQueued(DemandeMail::class, fn ($m) => $m->type === 'prise_en_charge');
    Mail::assertQueued(DemandeMail::class, 2); // prise en charge + réponse ; jamais la note interne

    // Le client ne voit pas la note interne et répond : la demande revient « en cours ».
    $portail = portailDe($this->client);
    Livewire::actingAs($portail)->test(PortalDemandeShow::class, ['demande' => $d])
        ->assertSee('Quel est le nom du collaborateur ?')->assertDontSee('Vérification interne du registre.')
        ->set('message', 'Il s’agit de M. Ben Ali.')->call('envoyer')->assertHasNoErrors();
    expect($d->fresh()->statut)->toBe('en_cours');
    Mail::assertQueued(NouvelleDemandeMail::class, fn ($m) => $m->type === 'message' && $m->hasTo($this->accueil->email));
});

it('résout en facturant une intervention, puis le client confirme et note', function () {
    $service = Service::query()->create(['nom' => 'Badge de remplacement', 'unite' => 'badge', 'prix_unitaire' => Money::parse('15')]);
    $this->badge->update(['service_id' => $service->id]);
    $this->actingAs($this->accueil);
    $d = app(Demandes::class)->creer($this->client, $this->badge, 'Badge perdu', 'Badge perdu hier.', null, 'portail');

    Livewire::actingAs($this->accueil)->test(DemandeShow::class, ['demande' => $d])
        ->call('ouvrirResolution')->assertSet('serviceId', (string) $service->id)
        ->set('facturer', true)->set('quantite', 2)->set('prix', '12,500')->call('resoudre')->assertHasNoErrors();

    $d->refresh();
    $conso = Consommation::query()->sole();
    expect($d->statut)->toBe('resolue')->and($d->consommation_id)->toBe($conso->id)
        ->and($conso->client_id)->toBe($this->client->id)->and($conso->quantite)->toBe(2)
        ->and($conso->prix_unitaire->millimes)->toBe(12_500)->and($conso->facture_id)->toBeNull()
        ->and($conso->note)->toContain($d->reference());
    Mail::assertQueued(DemandeMail::class, fn ($m) => $m->type === 'resolue');

    Livewire::actingAs(portailDe($this->client))->test(PortalDemandeShow::class, ['demande' => $d])
        ->set('note', 4)->set('commentaire', 'Rapide, merci')->call('confirmer')->assertHasNoErrors();
    expect($d->fresh())->statut->toBe('fermee')->note->toBe(4)->commentaire_note->toBe('Rapide, merci');
    expect(app(Demandes::class)->indicateurs()['note'])->toBe(4.0);
});

it('rouvre une demande résolue avec un nouveau délai', function () {
    $this->actingAs($this->accueil);
    $d = app(Demandes::class)->creer($this->client, $this->wifi, 'Wi-Fi coupé', 'Plus de connexion.', null, 'portail');
    app(Demandes::class)->resoudre($d, 'Box redémarrée.');
    $this->travel(10)->hours();

    Livewire::actingAs(portailDe($this->client))->test(PortalDemandeShow::class, ['demande' => $d])
        ->set('showRouvrir', true)->set('motif', 'Coupé de nouveau.')->call('rouvrir')->assertHasNoErrors();

    $d->refresh();
    expect($d->statut)->toBe('en_cours')->and($d->resolue_le)->toBeNull()
        ->and($d->echeance->equalTo(now()->addHours(4)))->toBeTrue()
        ->and($d->messages()->reorder()->latest('id')->value('contenu'))->toContain('Coupé de nouveau.');
    Mail::assertQueued(NouvelleDemandeMail::class, fn ($m) => $m->type === 'rouverte');
});

it('signale les demandes en retard dans la liste et sur le tableau de bord', function () {
    $this->actingAs($this->accueil);
    $retard = app(Demandes::class)->creer($this->client, $this->wifi, 'Wi-Fi coupé', 'Plus de connexion.', null, 'accueil');
    app(Demandes::class)->creer($this->client, DemandeCategorie::query()->where('nom', 'like', 'Mobilier%')->firstOrFail(), 'Chaise cassée', 'Pied cassé.', null, 'accueil');
    $this->travel(5)->hours();

    expect(Demande::query()->enRetard()->pluck('id')->all())->toBe([$retard->id]);

    // En attente d'une réponse du client : plus compté en retard.
    app(Demandes::class)->repondre($retard, 'Pouvez-vous redémarrer votre poste ?', false, true);
    expect(Demande::query()->enRetard()->count())->toBe(0)->and($retard->fresh()->enRetard())->toBeFalse();
    app(Demandes::class)->repondre($retard, 'Merci', false); // retour en cours

    Livewire::actingAs($this->accueil)->test(DemandeIndex::class)->set('vue', 'retard')
        ->assertSee('Wi-Fi coupé')->assertDontSee('Chaise cassée');
    Livewire::actingAs($this->accueil)->test(Dashboard::class)->assertSee('Demandes à traiter')->assertSee('1 en retard');
});

it('isole les demandes de chaque client sur le portail', function () {
    $autre = Client::factory()->create(['raison_sociale' => 'Beta SARL']);
    $this->actingAs($this->accueil);
    $sienne = app(Demandes::class)->creer($this->client, $this->wifi, 'Wi-Fi Alpha', 'x', null, 'accueil');
    $etrangere = app(Demandes::class)->creer($autre, $this->wifi, 'Wi-Fi Beta', 'x', null, 'accueil');

    $portail = portailDe($this->client);
    Livewire::actingAs($portail)->test(PortalDemandes::class)->assertSee('Wi-Fi Alpha')->assertDontSee('Wi-Fi Beta');
    $this->actingAs($portail)->get(route('portal.demandes.show', $sienne))->assertOk();
    $this->actingAs($portail)->get(route('portal.demandes.show', $etrangere))->assertNotFound();
    $this->actingAs($portail)->get(route('demandes.index'))->assertRedirect(); // le personnel seulement
});

it('réserve le traitement au personnel autorisé', function () {
    $compta = userWithRole(Role::Comptable);
    $this->actingAs($compta)->get(route('demandes.index'))->assertForbidden();
    $this->actingAs($this->accueil)->get(route('demandes.index'))->assertOk()->assertSee('Demandes et incidents');

    $d = app(Demandes::class)->creer($this->client, $this->wifi, 'Wi-Fi', 'x', null, 'accueil');
    Livewire::actingAs(portailDe($this->client))->test(PortalDemandeShow::class, ['demande' => $d])
        ->call('confirmer')->assertHasNoErrors();
    expect($d->fresh()->statut)->toBe('nouvelle'); // pas résolue : confirmation refusée
});

it('gère les catégories : ajout, modification, suppression refusée si utilisée', function () {
    $this->actingAs($this->accueil);
    app(Demandes::class)->creer($this->client, $this->wifi, 'Wi-Fi', 'x', null, 'accueil');

    $c = Livewire::actingAs($this->accueil)->test(DemandeIndex::class)->call('ouvrirCategories')
        ->set('nouvelleCategorie.nom', 'Parking')->set('nouvelleCategorie.priorite', 'basse')->set('nouvelleCategorie.delai_heures', 72)
        ->call('ajouterCategorie')->assertHasNoErrors();
    $parking = DemandeCategorie::query()->where('nom', 'Parking')->sole();
    expect($parking->priorite)->toBe('basse')->and($parking->delai_heures)->toBe(72);

    $c->set("categories.{$this->wifi->id}.delai_heures", 2)->call('enregistrerCategories')->assertHasNoErrors()
        ->call('supprimerCategorie', $this->wifi->id)->call('supprimerCategorie', $parking->id);
    expect($this->wifi->fresh()->delai_heures)->toBe(2)
        ->and(DemandeCategorie::query()->whereKey($this->wifi->id)->exists())->toBeTrue()
        ->and(DemandeCategorie::query()->whereKey($parking->id)->exists())->toBeFalse();
});
