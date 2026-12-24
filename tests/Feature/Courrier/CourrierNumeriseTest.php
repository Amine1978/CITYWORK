<?php

use App\Enums\Role;
use App\Jobs\EnvoyerAvisMobile;
use App\Livewire\Courrier\CourrierIndex;
use App\Livewire\Courrier\EnvoisIndex;
use App\Livewire\Courrier\PreferencesAvis;
use App\Livewire\Portal\PortalCourrier;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\CourrierFichier;
use App\Models\EnvoiNotification;
use App\Models\Formule;
use App\Notifications\CourrierRecu;
use App\Services\Mobile\Messager;
use App\Services\Numerisation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    Storage::fake('local');
    Notification::fake();
    $this->actingAs(userWithRole(Role::Accueil));
    $this->client = Client::factory()->create([
        'raison_sociale' => 'Atlas Conseil', 'email' => 'contact@atlas.tn',
        'mobile' => '+21698123456', 'notif_canaux' => ['email', 'sms', 'whatsapp'], 'notif_consentement_le' => now(),
    ]);
    $this->formule = Formule::factory()->create(['nom' => 'Domiciliation', 'reserve_bureau' => false]);
    Contrat::factory()->create(['client_id' => $this->client->id, 'formule_id' => $this->formule->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
});

function scan(string $nom = 'scan.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($nom, 200, 'application/pdf');
}

it('normalise les numéros mobiles et ne retient que les canaux consentis', function () {
    expect(Messager::normaliser('98 123 456'))->toBe('+21698123456')
        ->and(Messager::normaliser('0033 6 12 34 56 78'))->toBe('+33612345678')
        ->and(Messager::normaliser('12'))->toBeNull()
        ->and($this->client->canauxAvis())->toBe(['email', 'sms', 'whatsapp']);

    $this->client->update(['notif_consentement_le' => null]);
    expect($this->client->fresh()->canauxAvis())->toBe(['email']);
    $this->client->update(['email' => null, 'notif_canaux' => null]);
    expect($this->client->fresh()->canauxAvis())->toBe([]);
});

it('prévient le client par e-mail, SMS et WhatsApp (simulation) et journalise les envois', function () {
    Livewire::test(CourrierIndex::class)
        ->set('client_id', (string) $this->client->id)->set('typeRecu', 'recommande')->set('expediteur', 'Recette des finances')
        ->assertSee('Avis par E-mail, SMS et WhatsApp')
        ->call('enregistrer')->assertHasNoErrors();

    $courrier = Courrier::query()->sole();
    expect($courrier->notifie_le)->not->toBeNull()->and($courrier->scan_statut)->toBeNull();
    Notification::assertSentOnDemandTimes(CourrierRecu::class, 1);

    $envois = EnvoiNotification::query()->orderBy('canal')->get();
    expect($envois->pluck('canal')->all())->toBe(['email', 'sms', 'whatsapp'])
        ->and($envois->where('canal', 'sms')->first()->statut)->toBe('simule')
        ->and($envois->where('canal', 'sms')->first()->destinataire)->toBe('+21698123456')
        ->and($envois->where('canal', 'sms')->first()->message)->toBe('CITYWORK : nouveau courrier (recommandé de Recette des finances) du 10/03/2027 à retirer à l’accueil.');

    Livewire::test(EnvoisIndex::class)->assertOk()->assertSee('Atlas Conseil')->assertSee('Simulé')
        ->set('canal', 'whatsapp')->assertSee('+21698123456');
});

it('envoie réellement par Twilio ou WhatsApp Cloud API et note les échecs', function () {
    config(['citywork.mobile.sms' => 'twilio', 'citywork.mobile.whatsapp' => 'meta',
        'citywork.mobile.twilio' => ['sid' => 'AC1', 'token' => 't', 'sms_from' => '+15005550006', 'whatsapp_from' => null],
        'citywork.mobile.meta' => ['token' => 'w', 'phone_number_id' => '123', 'version' => 'v21.0', 'template' => 'avis_courrier', 'langue' => 'fr']]);
    Http::fake([
        'api.twilio.com/*' => Http::response(['sid' => 'SM42'], 201),
        'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template not approved']], 400),
    ]);

    (new EnvoyerAvisMobile($this->client->id, null, 'sms', '+21698123456', 'Bonjour'))->handle(app(Messager::class));
    (new EnvoyerAvisMobile($this->client->id, null, 'whatsapp', '+21698123456', 'Bonjour'))->handle(app(Messager::class));

    Http::assertSent(fn ($r) => str_contains($r->url(), 'Accounts/AC1/Messages.json') && $r['To'] === '+21698123456' && $r['Body'] === 'Bonjour');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'v21.0/123/messages') && $r['to'] === '21698123456' && $r['template']['name'] === 'avis_courrier');
    expect(EnvoiNotification::query()->where('canal', 'sms')->sole())->statut->toBe('envoye')->reference->toBe('SM42');
    $echec = EnvoiNotification::query()->where('canal', 'whatsapp')->sole();
    expect($echec->statut)->toBe('echec')->and($echec->erreur)->toContain('Template not approved');

    // Renvoi depuis le journal.
    Queue::fake();
    Livewire::test(EnvoisIndex::class)->call('renvoyer', $echec->id)->assertHasNoErrors();
    Queue::assertPushed(EnvoyerAvisMobile::class, fn ($j) => $j->canal === 'whatsapp');
});

it('joint un scan à la réception, le facture selon la formule et prévient « scan disponible »', function () {
    Livewire::test(CourrierIndex::class)
        ->set('client_id', (string) $this->client->id)->set('scans', [scan('lettre-p1.pdf'), scan('lettre-p2.pdf')])
        ->call('enregistrer')->assertHasNoErrors();

    $courrier = Courrier::query()->with('fichiers')->sole();
    expect($courrier->estNumerise())->toBeTrue()->and($courrier->fichiers)->toHaveCount(2)
        ->and($courrier->consommation_id)->not->toBeNull();
    Storage::disk('local')->assertExists($courrier->fichiers->first()->fichier);

    $conso = Consommation::query()->sole();
    expect($conso->prix_unitaire->millimes)->toBe(2000)->and($conso->designation)->toContain('Numérisation de courrier')
        ->and($conso->facture_id)->toBeNull();
    expect(EnvoiNotification::query()->where('canal', 'sms')->sole()->message)->toContain('le scan de votre lettre')->toContain('/portail/courrier');
    Notification::assertSentOnDemand(CourrierRecu::class, fn (CourrierRecu $n) => $n->scan);

    // Formule avec scan inclus : pas de consommation.
    $this->formule->update(['numerisation_incluse' => true]);
    $c2 = $this->client->courriers()->create(['type' => 'lettre', 'recu_le' => '2027-03-10']);
    app(Numerisation::class)->joindre($c2, [scan()], notifier: false);
    expect(Consommation::query()->count())->toBe(1)->and($c2->fresh()->consommation_id)->toBeNull();

    // Retirer le scan : fichiers et consommation supprimés tant qu'elle n'est pas facturée.
    $chemin = $courrier->fichiers->first()->fichier;
    Livewire::test(CourrierIndex::class)->call('retirerScan', $courrier->id)->assertHasNoErrors();
    expect($courrier->fresh()->scanDemande())->toBeTrue()->and(Consommation::query()->count())->toBe(0)
        ->and(CourrierFichier::query()->where('courrier_id', $courrier->id)->count())->toBe(0);
    Storage::disk('local')->assertMissing($chemin);
});

it('numérise d’office ou à la demande, et joint le scan depuis la liste', function () {
    $this->client->update(['numerisation_auto' => true, 'notif_canaux' => ['email']]);
    Livewire::test(CourrierIndex::class)->set('client_id', (string) $this->client->id)->call('enregistrer');
    $courrier = Courrier::query()->sole();
    expect($courrier->scanDemande())->toBeTrue();

    Livewire::test(CourrierIndex::class)->set('statut', 'a_numeriser')->assertSee('Atlas Conseil')->assertSee('À numériser')
        ->call('openScan', $courrier->id)->assertSet('showScan', true)
        ->set('scanFichiers', [UploadedFile::fake()->create('virus.exe', 10)])->call('joindreScan')->assertHasErrors('scanFichiers.0')
        ->set('scanFichiers', [UploadedFile::fake()->image('enveloppe.jpg')])->set('scanContenu', false)->call('joindreScan')->assertHasNoErrors();

    expect($courrier->fresh())->estNumerise()->toBeTrue()->scan_contenu->toBeFalse();
    expect(fn () => app(Numerisation::class)->demander($courrier->fresh(), true))->toThrow(DomainException::class);
});

it('portail : le client voit son courrier, demande un scan, consulte le fichier ; isolation', function () {
    $autre = Contrat::factory()->create()->client;
    $pli = $this->client->courriers()->create(['type' => 'lettre', 'recu_le' => '2027-03-09', 'expediteur' => 'CNSS']);
    $scanne = $this->client->courriers()->create(['type' => 'colis', 'recu_le' => '2027-03-08']);
    app(Numerisation::class)->joindre($scanne, [scan('colis.pdf')], notifier: false);
    $fichier = CourrierFichier::query()->sole();
    $autrePli = $autre->courriers()->create(['type' => 'lettre', 'recu_le' => '2027-03-09', 'expediteur' => 'Banque Zitouna']);

    $this->actingAs($portail = userWithRole(Role::Client, ['client_id' => $this->client->id]));
    $this->get(route('portal.courrier'))->assertOk()->assertSee('Mon courrier')->assertSee('CNSS')->assertSee('colis.pdf')->assertDontSee('Banque Zitouna');
    $this->get(route('portal.courrier.fichier', $fichier))->assertOk();

    Livewire::test(PortalCourrier::class)->call('demanderScan', $pli->id)->assertHasNoErrors();
    expect($pli->fresh())->scanDemande()->toBeTrue()->scan_par_client->toBeTrue();

    // Préférences : SMS sans accord refusé, puis accepté.
    Livewire::test(PreferencesAvis::class, ['client' => $this->client])->call('edit')
        ->set('canaux', ['sms'])->set('mobile', '22 333 444')->set('consentement', false)->call('save')->assertHasErrors('consentement')
        ->set('consentement', true)->call('save')->assertHasNoErrors();
    expect($this->client->fresh())->mobile->toBe('+21622333444')->notif_canaux->toBe(['sms']);
    Livewire::test(PreferencesAvis::class, ['client' => $autre])->assertForbidden();

    // Un autre client n'ouvre pas le scan.
    $this->actingAs(userWithRole(Role::Client, ['client_id' => $autre->id]));
    $this->get(route('portal.courrier.fichier', $fichier))->assertNotFound();

    // Ni demander le scan du pli d'un autre client.
    $this->actingAs($portail);
    expect(fn () => Livewire::test(PortalCourrier::class)->call('demanderScan', $autrePli->id))->toThrow(ModelNotFoundException::class);
    expect($autrePli->fresh()->scan_statut)->toBeNull();
});
