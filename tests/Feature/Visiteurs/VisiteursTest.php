<?php

use App\Enums\Role;
use App\Exports\VisiteursExport;
use App\Jobs\EnvoyerAvisMobile;
use App\Livewire\Dashboard;
use App\Livewire\Portal\PortalVisiteurs;
use App\Livewire\Visiteurs\VisiteurIndex;
use App\Models\Client;
use App\Models\EnvoiNotification;
use App\Models\Visiteur;
use App\Notifications\VisiteurArrive;
use App\Services\Visiteurs;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'Africa/Tunis'));
    Notification::fake();
    Queue::fake();
    $this->accueil = userWithRole(Role::Accueil);
    $this->client = Client::factory()->create([
        'raison_sociale' => 'Alpha Conseil', 'email' => 'alpha@example.tn', 'mobile' => '+21698123456',
        'notif_canaux' => ['email', 'sms'], 'notif_consentement_le' => now(),
    ]);
});

it('enregistre une arrivée non annoncée : badge du jour, pièce chiffrée, avis au client', function () {
    $c = Livewire::actingAs($this->accueil)->test(VisiteurIndex::class)
        ->call('nouvelleArrivee')->set('client_id', (string) $this->client->id)->set('nom', 'Sami Trabelsi')
        ->set('societe', 'Beta SARL')->set('piece_type', 'cin')->set('piece_numero', '0912 3456')->set('motif', 'Rendez-vous')
        ->call('enregistrer')->assertHasNoErrors();

    $v = Visiteur::query()->sole();
    expect($v->statut)->toBe('present')->and($v->badge)->toBe(1)->and($v->badgeLibelle())->toBe('V-001')
        ->and($v->piece_numero)->toBe('09123456')->and($v->pieceMasquee())->toBe('CIN ••••3456')
        ->and($v->notifie_le)->not->toBeNull()->and($v->enregistre_par)->toBe($this->accueil->id);
    // Chiffré au repos.
    $brut = DB::table('visiteurs')->where('id', $v->id)->value('piece_numero');
    expect($brut)->not->toContain('09123456');

    Notification::assertSentOnDemand(VisiteurArrive::class);
    Queue::assertPushed(EnvoyerAvisMobile::class, fn ($j) => $j->canal === 'sms' && str_contains($j->message, 'Sami Trabelsi (Beta SARL)'));
    expect(EnvoiNotification::query()->where('client_id', $this->client->id)->where('canal', 'email')->exists())->toBeTrue();

    // Deuxième visiteur du jour : V-002 ; le lendemain, la numérotation repart.
    app(Visiteurs::class)->enregistrerArrivee(['client_id' => null, 'nom' => 'Livreur'], false);
    expect(Visiteur::query()->max('badge'))->toBe(2);
    $this->travel(1)->day();
    expect(app(Visiteurs::class)->enregistrerArrivee(['client_id' => null, 'nom' => 'Livreur'], false)->badge)->toBe(1);
});

it('le client annonce un visiteur, l’accueil valide son arrivée puis son départ', function () {
    $portail = userWithRole(Role::Client, ['client_id' => $this->client->id]);
    Livewire::actingAs($portail)->test(PortalVisiteurs::class)
        ->set('nom', 'Leila Ben Salah')->set('societe', 'Gamma')->set('date', '2027-03-10')->set('heure', '14:30')
        ->call('annoncer')->assertHasNoErrors();

    $v = Visiteur::query()->sole();
    expect($v->statut)->toBe('annonce')->and($v->client_id)->toBe($this->client->id)
        ->and($v->attendu_le->format('Y-m-d H:i'))->toBe('2027-03-10 14:30')->and($v->annonce_par)->toBe($portail->id);
    Notification::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2027-03-10 14:25', 'Africa/Tunis'));
    Livewire::actingAs($this->accueil)->test(VisiteurIndex::class)
        ->assertSee('Leila Ben Salah')
        ->call('accueillir', $v->id)->assertSet('nom', 'Leila Ben Salah')
        ->set('piece_numero', 'X1234567')->set('piece_type', 'passeport')->call('enregistrer')->assertHasNoErrors()
        ->call('depart', $v->id);

    $v->refresh();
    expect($v->statut)->toBe('parti')->and($v->arrive_le->format('H:i'))->toBe('14:25')->and($v->parti_le)->not->toBeNull()
        ->and($v->piece_type)->toBe('passeport')->and($v->badge)->toBe(1);
    Notification::assertSentOnDemand(VisiteurArrive::class);
});

it('refuse une annonce dans le passé et permet au client d’annuler', function () {
    $portail = userWithRole(Role::Client, ['client_id' => $this->client->id]);
    Livewire::actingAs($portail)->test(PortalVisiteurs::class)
        ->set('nom', 'Retard')->set('date', '2027-03-09')->call('annoncer')->assertHasErrors('date');

    $c = Livewire::actingAs($portail)->test(PortalVisiteurs::class)
        ->set('nom', 'Karim')->set('date', '2027-03-12')->set('heure', '11:00')->call('annoncer')->assertHasNoErrors();
    $v = Visiteur::query()->sole();
    $c->call('annuler', $v->id);
    expect($v->fresh()->statut)->toBe('annule');
});

it('isole les visiteurs de chaque client sur le portail', function () {
    $autre = Client::factory()->create();
    $s = app(Visiteurs::class);
    $mien = $s->annoncer($this->client, ['nom' => 'Visiteur Alpha'], now()->addDay());
    $sien = $s->annoncer($autre, ['nom' => 'Visiteur Beta'], now()->addDay());

    $portail = userWithRole(Role::Client, ['client_id' => $this->client->id]);
    $c = Livewire::actingAs($portail)->test(PortalVisiteurs::class)->assertSee('Visiteur Alpha')->assertDontSee('Visiteur Beta');
    expect(fn () => $c->call('annuler', $sien->id))->toThrow(ModelNotFoundException::class);
    expect($sien->fresh()->statut)->toBe('annonce');
    $this->actingAs($portail)->get(route('visiteurs.index'))->assertForbidden();
    $this->actingAs($portail)->get(route('visiteurs.badge', $mien))->assertForbidden();
});

it('imprime le badge en PDF au format carte', function () {
    $v = app(Visiteurs::class)->enregistrerArrivee(['client_id' => $this->client->id, 'nom' => 'Sami Trabelsi'], false);

    $r = $this->actingAs($this->accueil)->get(route('visiteurs.badge', $v))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $r->getContent(), 0, 4))->toBe('%PDF');
    $this->actingAs(userWithRole(Role::Comptable))->get(route('visiteurs.badge', $v))->assertForbidden();
});

it('clôt la journée et anonymise les fiches au-delà de la durée de conservation', function () {
    $s = app(Visiteurs::class);
    $ancien = $s->enregistrerArrivee(['client_id' => $this->client->id, 'nom' => 'Ancien Visiteur', 'societe' => 'Delta', 'piece_type' => 'cin', 'piece_numero' => '01234567'], false);
    $this->travel(13)->months();
    $s->annoncer($this->client, ['nom' => 'Non venu'], now()->addHour());
    $oublie = $s->enregistrerArrivee(['client_id' => null, 'nom' => 'Départ oublié'], false);
    $this->travel(1)->day();

    $r = $s->entretien();
    expect($r)->toBe(['absents' => 1, 'clos' => 2, 'anonymises' => 1])
        ->and($oublie->fresh()->statut)->toBe('parti');
    $ancien->refresh();
    expect($ancien->nom)->toBe('Visiteur anonymisé')->and($ancien->societe)->toBeNull()->and($ancien->piece_numero)->toBeNull()
        ->and($ancien->anonymise_le)->not->toBeNull();
    $this->artisan('citywork:visiteurs')->assertSuccessful();
});

it('exporte le registre sans pièce d’identité ni téléphone', function () {
    Excel::fake();
    app(Visiteurs::class)->enregistrerArrivee(['client_id' => $this->client->id, 'nom' => 'Sami', 'piece_type' => 'cin', 'piece_numero' => '09123456', 'telephone' => '+21622000000'], false);

    Livewire::actingAs($this->accueil)->test(VisiteurIndex::class)->set('vue', 'historique')
        ->set('du', '2027-03-01')->set('au', '2027-03-31')->call('export');
    Excel::assertDownloaded('registre-visiteurs-2027-03-01-2027-03-31.xlsx', function (VisiteursExport $e) {
        $feuille = $e->sheets()[0];
        $lignes = iterator_to_array((fn () => $this->lignes())->call($feuille));

        return count($lignes) === 1 && $lignes[0][3] === 'Sami' && ! in_array('09123456', $lignes[0], true) && ! in_array('+21622000000', $lignes[0], true);
    });
});

it('affiche les visiteurs présents au tableau de bord et réserve le registre à l’accueil et l’admin', function () {
    app(Visiteurs::class)->enregistrerArrivee(['client_id' => null, 'nom' => 'Livreur'], false);
    Livewire::actingAs($this->accueil)->test(Dashboard::class)->assertSee('Visiteurs présents');
    $this->actingAs($this->accueil)->get(route('visiteurs.index'))->assertOk();
    $this->actingAs(userWithRole(Role::Comptable))->get(route('visiteurs.index'))->assertForbidden();
});
