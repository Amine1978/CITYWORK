<?php

use App\Enums\Role;
use App\Livewire\Dossiers\DossierClient;
use App\Livewire\Dossiers\DossierIndex;
use App\Livewire\Parametres\PiecesCatalogue;
use App\Mail\DossierRelanceMail;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\DossierPiece;
use App\Models\Formule;
use App\Models\PieceType;
use App\Services\Dossiers;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    Storage::fake('local');
    $this->actingAs(userWithRole(Role::Admin));
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'email' => 'contact@atlas.tn']);
    $this->contrat = Contrat::factory()->create([
        'client_id' => $this->client->id,
        'formule_id' => Formule::factory()->create(['nom' => 'Domiciliation', 'reserve_bureau' => false])->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    $this->service = app(Dossiers::class);
    $this->rne = PieceType::query()->where('nom', 'like', 'Extrait du registre%')->firstOrFail();
});

function pdf(string $nom = 'piece.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($nom, 120, 'application/pdf');
}

it('demande les pièces selon le type de client et calcule l’état du dossier', function () {
    $etat = $this->service->etat($this->client);
    $noms = collect($etat['lignes'])->map(fn ($l) => $l['type']->nom)->all();
    expect($noms)->toContain('Statuts de la société')->not->toContain('Patente ou déclaration d’existence')
        ->and($etat['complet'])->toBeFalse()
        ->and($etat['obligatoires'])->toBe(4)
        ->and($this->service->concerne($this->client))->toBeTrue();

    $this->client->update(['personne' => Client::PHYSIQUE]);
    $noms = collect($this->service->etat($this->client->fresh())['lignes'])->map(fn ($l) => $l['type']->nom)->all();
    expect($noms)->toContain('Patente ou déclaration d’existence')->not->toContain('Statuts de la société');
});

it('bloque l’attestation tant que le dossier est incomplet ou qu’une pièce a expiré', function () {
    $url = route('contrats.download', ['contrat' => $this->contrat, 'type' => 'attestation', 'format' => 'pdf']);
    $this->get($url)->assertForbidden();

    dossierComplet($this->client);
    $this->get($url)->assertOk();

    // L'extrait RNE expire : attestation de nouveau bloquée.
    DossierPiece::query()->where('piece_type_id', $this->rne->id)->update(['expire_le' => '2027-03-01']);
    $this->get($url)->assertForbidden();
    expect(collect($this->service->etat($this->client)['lignes'])->firstWhere('type.id', $this->rne->id)['statut'])->toBe(Dossiers::EXPIREE);
});

it('le centre dépose une pièce validée d’office, avec la validité proposée', function () {
    $piece = $this->service->deposer($this->client, $this->rne, pdf('rne.pdf'), CarbonImmutable::parse('2027-03-01'), null, parClient: false);

    expect($piece->statut)->toBe(DossierPiece::VALIDEE)
        ->and($piece->expire_le->toDateString())->toBe('2027-06-01')
        ->and($piece->nom_original)->toBe('rne.pdf');
    Storage::disk('local')->assertExists($piece->fichier);

    // Bientôt expirée (alerte 30 jours) au 10/05/2027.
    $this->travelTo(CarbonImmutable::parse('2027-05-10'));
    expect(collect($this->service->etat($this->client)['lignes'])->firstWhere('type.id', $this->rne->id)['statut'])->toBe(Dossiers::BIENTOT);

    $this->get(route('dossiers.piece', $piece))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(fn () => $this->service->supprimer($piece))->toThrow(DomainException::class);
    expect(fn () => $this->service->deposer($this->client, $this->rne, UploadedFile::fake()->create('virus.exe', 10), null, null, false))->toThrow(DomainException::class);
});

it('portail : le client dépose, le centre valide ou refuse ; isolation entre clients', function () {
    $autre = Contrat::factory()->create()->client;
    $portail = userWithRole(Role::Client, ['client_id' => $this->client->id]);
    $this->actingAs($portail);
    $statuts = PieceType::query()->where('nom', 'Statuts de la société')->firstOrFail();

    $this->get(route('portal.dossier'))->assertOk()->assertSee('Mon dossier de domiciliation');
    Livewire::test(DossierClient::class, ['client' => $this->client])
        ->call('openDeposer', $statuts->id)->set('fichier', pdf('statuts.pdf'))->call('deposer')->assertHasNoErrors()
        ->assertSee('À valider');
    $piece = DossierPiece::query()->sole();
    expect($piece->statut)->toBe(DossierPiece::EN_ATTENTE)->and($piece->par_client)->toBeTrue();
    $this->get(route('portal.dossier.piece', $piece))->assertOk();

    // Le client ne valide pas lui-même.
    Livewire::test(DossierClient::class, ['client' => $this->client])->call('openValider', $piece->id)->assertForbidden();

    // Un autre client ne voit ni le dossier ni la pièce.
    $this->actingAs(userWithRole(Role::Client, ['client_id' => $autre->id]));
    $this->get(route('portal.dossier.piece', $piece))->assertNotFound();
    Livewire::test(DossierClient::class, ['client' => $this->client])->assertForbidden();

    // Le centre refuse, le client renvoie, le centre valide.
    $this->actingAs(userWithRole(Role::Accueil));
    Livewire::test(DossierClient::class, ['client' => $this->client])
        ->call('openRefuser', $piece->id)->set('motif', 'Document illisible')->call('refuser')->assertHasNoErrors();
    expect($piece->fresh()->statut)->toBe(DossierPiece::REFUSEE);

    $this->actingAs($portail);
    Livewire::test(DossierClient::class, ['client' => $this->client])->assertSee('Document illisible')
        ->call('openDeposer', $statuts->id)->set('fichier', pdf('statuts-v2.pdf'))->call('deposer')->assertHasNoErrors();
    $nouvelle = DossierPiece::query()->latest('id')->first();

    $this->actingAs(userWithRole(Role::Accueil));
    Livewire::test(DossierClient::class, ['client' => $this->client])
        ->call('openValider', $nouvelle->id)->call('valider')->assertHasNoErrors();
    expect($nouvelle->fresh()->statut)->toBe(DossierPiece::VALIDEE);

    // Le comptable consulte sans déposer.
    $this->actingAs(userWithRole(Role::Comptable));
    Livewire::test(DossierClient::class, ['client' => $this->client])->call('openDeposer')->assertForbidden();
});

it('relance le client par e-mail, à la main et automatiquement', function () {
    Mail::fake();
    Livewire::test(DossierClient::class, ['client' => $this->client])->call('relancer');
    Mail::assertSent(DossierRelanceMail::class, fn ($m) => $m->hasTo('contact@atlas.tn') && count($m->pieces) === 4);
    expect($this->client->fresh()->dossier_relance_le->toDateString())->toBe('2027-03-10');

    // Automatique : pas avant le délai (15 jours), puis relancé ; un dossier complet n'est pas relancé.
    expect($this->service->relancesAutomatiques()['relances'])->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2027-03-26'));
    expect($this->service->relancesAutomatiques())->toBe(['relances' => 1, 'ignores' => 0]);
    dossierComplet($this->client);
    $this->travelTo(CarbonImmutable::parse('2027-04-20'));
    expect($this->service->relancesAutomatiques())->toBe(['relances' => 0, 'ignores' => 1]);
    Mail::assertSentCount(2);

    $this->artisan('citywork:dossiers')->assertSuccessful();
});

it('liste des dossiers, tuile du tableau de bord et catalogue réglable', function () {
    Livewire::test(DossierIndex::class)->assertSee('Atlas Conseil')->set('vue', 'complets')->assertDontSee('Atlas Conseil');
    $this->get(route('dashboard'))->assertOk()->assertSee('Dossiers incomplets');

    Livewire::test(PiecesCatalogue::class)
        ->call('create')->set('nom', 'Attestation bancaire')->set('pour', 'morale')->set('validite', '6')->call('save')->assertHasNoErrors();
    expect(PieceType::query()->where('nom', 'Attestation bancaire')->value('validite_mois'))->toBe(6);
    expect($this->service->etat($this->client)['obligatoires'])->toBe(5);

    // Une pièce déjà déposée ne se supprime pas du catalogue.
    $this->service->deposer($this->client, $this->rne, pdf(), null, null, false);
    Livewire::test(PiecesCatalogue::class)->call('delete', $this->rne->id);
    expect(PieceType::query()->whereKey($this->rne->id)->exists())->toBeTrue();

    $this->actingAs(userWithRole(Role::Accueil));
    Livewire::test(PiecesCatalogue::class)->assertForbidden();
});
