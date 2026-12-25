<?php

use App\Actions\Contrats\ResilierContrat;
use App\Enums\Role;
use App\Enums\TypeActe;
use App\Livewire\Contrats\ContratDocument;
use App\Livewire\Parametres\ModelesDocuments;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Formule;
use App\Services\ModelesActes;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $client = Client::factory()->create(['raison_sociale' => 'Nova Digital', 'compte_comptable' => '411050', 'contact' => 'Sami Ben Ali']);
    $this->domiciliation = Contrat::factory()->create([
        'client_id' => $client->id,
        'formule_id' => Formule::factory()->create(['nom' => 'Domiciliation Pro', 'reserve_bureau' => false])->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    $bureau = Bureau::factory()->create(['intitule' => 'B-12']);
    $this->location = Contrat::factory()->create([
        'formule_id' => Formule::factory()->create(['nom' => 'Bureau privé', 'reserve_bureau' => true])->id,
        'bureau_id' => $bureau->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    app(Reservations::class)->reserver($bureau, $this->location->client, $this->location->date_debut, $this->location->date_fin, $this->location);
});

it('ajoute le contrat de résiliation aux documents dès que le contrat est résilié', function () {
    // Avant la résiliation : pas de document.
    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'resiliation']))->assertForbidden();
    Livewire::test(ContratDocument::class, ['contrat' => $this->domiciliation, 'type' => 'contrat'])->assertDontSee('Contrat de résiliation');

    app(ResilierContrat::class)->handle($this->domiciliation, CarbonImmutable::parse('2027-04-30'), 'Transfert du siège à Sfax', parClient: true, demandeLe: CarbonImmutable::parse('2027-03-01'));

    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'resiliation']))->assertOk()
        ->assertSee('Contrat de résiliation')
        ->assertSee('contrat du 01/01/2027 au 31/12/2027 · résilié au 30/04/2027')
        ->assertSee('à l’initiative du Client, à la suite de la demande du 01/03/2027 (motif : Transfert du siège à Sfax)', false)
        ->assertSee('30/04/2027')
        ->assertSee('transférer son siège social')
        ->assertSee('« Lu et approuvé », signature et cachet', false)
        ->assertSee('Fait à Tunis, le 10/03/2027');

    // Onglet à côté du contrat, PDF et Word.
    Livewire::test(ContratDocument::class, ['contrat' => $this->domiciliation->fresh(), 'type' => 'contrat'])->assertSee('Contrat de résiliation');
    $pdf = $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'resiliation', 'format' => 'pdf']));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->headers->get('Content-Disposition'))->toContain('Resiliation-411050-2027-04-30.pdf');
    $word = $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'resiliation', 'format' => 'docx']));
    $word->assertOk()->assertDownload('Resiliation-411050-2027-04-30.docx');
    expect(docxTexte(fichierTelecharge($word)))->toContain('Contrat de résiliation')->toContain('Article 6 – Litiges');
});

it('adapte le texte à un contrat de location résilié par le centre', function () {
    app(ResilierContrat::class)->handle($this->location, CarbonImmutable::parse('2027-03-31'), '');

    $this->get(route('contrats.document', ['contrat' => $this->location, 'type' => 'resiliation']))->assertOk()
        ->assertSee('à l’initiative du Centre', false)
        ->assertDontSee('motif :')
        ->assertSee('libérer l’espace mis à sa disposition (bureau « B-12 »)', false)
        ->assertDontSee('siège social');
});

it('le client le télécharge sur le portail, seulement pour son contrat résilié', function () {
    $portail = userWithRole(Role::Client, ['client_id' => $this->domiciliation->client_id]);
    $this->actingAs($portail);
    $url = route('portal.contrats.download', [$this->domiciliation, 'resiliation', 'pdf']);
    $this->get($url)->assertForbidden();
    $this->get(route('portal.home'))->assertDontSee('Contrat de résiliation');

    $this->actingAs(userWithRole(Role::Admin));
    app(ResilierContrat::class)->handle($this->domiciliation, CarbonImmutable::parse('2027-04-30'), 'Fin d’activité');
    app(ResilierContrat::class)->handle($this->location, CarbonImmutable::parse('2027-04-30'), 'Fin d’activité');

    $this->actingAs($portail);
    $this->get(route('portal.home'))->assertSee('Contrat de résiliation');
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('portal.contrats.download', [$this->location, 'resiliation', 'pdf']))->assertNotFound(); // pas son contrat
});

it('se modifie dans les modèles de documents, avec ses champs et un aperçu', function () {
    expect(app(ModelesActes::class)->erreurs(TypeActe::Resiliation, ModelesActes::origine(TypeActe::Resiliation)))->toBe([]);

    $contenu = ModelesActes::origine(TypeActe::Resiliation);
    $contenu['articles'][2]['texte'] = 'Préavis réduit à {preavis_mois} mois, sortie le {date_sortie}.';
    app(ModelesActes::class)->enregistrer(TypeActe::Resiliation, $contenu);
    app(ResilierContrat::class)->handle($this->domiciliation, CarbonImmutable::parse('2027-04-30'), '');

    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'resiliation']))->assertOk()
        ->assertSee('Préavis réduit à 1 mois, sortie le 30/04/2027.');

    Livewire::test(ModelesDocuments::class, ['type' => 'resiliation'])
        ->assertSee('Contrat de résiliation')->assertSee('date_sortie')
        ->assertSee('Préavis réduit à 1 mois');
});
