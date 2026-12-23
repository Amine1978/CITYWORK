<?php

use App\Enums\Role;
use App\Enums\StatutElFatoora;
use App\Livewire\Factures\ElFatooraIndex;
use App\Livewire\Factures\FactureShow;
use App\Models\Centre;
use App\Models\Client;
use App\Services\ElFatoora\ElFatoora;
use App\Services\ElFatoora\Signature\Certificat;
use App\Services\ElFatoora\Signature\XadesSignataire;
use App\Support\Documents;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    config(['citywork.elfatoora.actif' => true, 'citywork.elfatoora.mode' => 'simulation']);
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->admin = userWithRole(Role::Admin);
    $this->actingAs($this->admin);
    Centre::current()->update(['matricule_fiscal' => '1234567/A/B/M/000']);
    $this->facture = factureAbonnement(950_000, ['client_id' => Client::factory()->create(['identifiant_fiscal' => '7654321/B/A/M/000', 'raison_sociale' => 'Atlas Conseil'])->id]);
    $this->suivi = $this->facture->electronique()->firstOrFail();
});

it('affiche la référence TTN sur la fiche, dans la liste, le PDF et le Word', function () {
    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->assertSee('Facture électronique')->assertSee('Validée TTN')->assertSee($this->suivi->reference_ttn)->assertSee('XML validé TTN');

    Livewire::test(ElFatooraIndex::class)
        ->assertSee($this->facture->numero)->assertSee('Atlas Conseil')->assertSee('Simulation')->assertSee('1234567/A/B/M/000');

    $pdf = $this->get(route('factures.download', ['facture' => $this->facture, 'format' => 'pdf']));
    $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
    $html = view('documents.piece', ['doc' => Documents::facture($this->facture->fresh())])->render();
    expect($html)->toContain('Copie de la facture électronique enregistrée chez TTN sous la référence : '.$this->suivi->reference_ttn)
        ->toContain('data:image/png;base64,');

    $this->get(route('factures.download', ['facture' => $this->facture, 'format' => 'docx']))->assertOk();
    $this->get(route('elfatoora.xml', ['piece' => $this->suivi, 'version' => 'ttn']))->assertOk()
        ->assertHeader('content-type', 'application/xml; charset=UTF-8')->assertSee('RefTtnVal', false);
});

it('fiche « À compléter » : message, lien vers le client, renvoi après correction', function () {
    $client = Client::factory()->create(['identifiant_fiscal' => null, 'raison_sociale' => 'Hamza Riahi']);
    $f = factureAbonnement(90_000, ['client_id' => $client->id]);
    $suivi = $f->electronique()->firstOrFail();

    $c = Livewire::test(FactureShow::class, ['facture' => $f])
        ->assertSee('À compléter')->assertSee('Compléter la fiche de Hamza Riahi')->assertSee('Envoyer à TTN');

    $client->update(['identifiant_fiscal' => '09876543']);
    $c->call('envoyerTtn', $suivi->id)->assertDispatched('toast');
    expect($suivi->fresh()->statut)->toBe(StatutElFatoora::Validee);

    Livewire::test(ElFatooraIndex::class, ['statut' => 'a_completer'])->assertDontSee($f->numero);
});

it('import du XML signé depuis la page de suivi', function () {
    // L'horloge avancée ferait passer l'envoi temporaire pour périmé (nettoyage Livewire).
    config(['livewire.temporary_file_upload.cleanup' => false]);
    config(['citywork.elfatoora.mode' => 'test', 'citywork.elfatoora.certificat' => null]);
    $this->suivi->update(['statut' => StatutElFatoora::Rejetee]);
    app(ElFatoora::class)->preparer($this->suivi);
    expect($this->suivi->fresh()->statut)->toBe(StatutElFatoora::ASigner);
    $this->get(route('elfatoora.xml', ['piece' => $this->suivi, 'version' => 'depose']))->assertOk()
        ->assertDownload($this->facture->numero.'-a-signer.xml');

    $mauvais = UploadedFile::fake()->createWithContent('x.xml', (string) $this->suivi->fresh()->xml);
    Livewire::test(ElFatooraIndex::class)->call('ouvrirImport', $this->suivi->id)
        ->set('xmlSigne', $mauvais)->call('importerSigne')->assertHasErrors('xmlSigne')
        ->assertSee('signature SigFrs absente');

    // Hors simulation sans accès TTN configurés : le dépôt échoue proprement (statut Erreur).
    $signe = app(XadesSignataire::class)->signer((string) $this->suivi->fresh()->xml, Certificat::simulation());
    $fichier = UploadedFile::fake()->createWithContent('signe.xml', $signe); // gardé en variable : fichier temporaire
    Livewire::test(ElFatooraIndex::class)->call('ouvrirImport', $this->suivi->id)
        ->set('xmlSigne', $fichier)->call('importerSigne')->assertHasNoErrors();
    expect($this->suivi->fresh())->statut->toBe(StatutElFatoora::Erreur)->xml->toBe($signe);
});

it('réserve les actions aux gestionnaires de factures', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    Livewire::test(ElFatooraIndex::class)->assertOk()->assertDontSee('Traiter les pièces en attente')
        ->call('envoyerTtn', $this->suivi->id)->assertForbidden();

    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('elfatoora.index'))->assertForbidden();
    $this->get(route('elfatoora.xml', ['piece' => $this->suivi, 'version' => 'depose']))->assertForbidden();
});
