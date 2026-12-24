<?php

use App\Enums\Periode;
use App\Enums\Role;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Contrats\ContratDocument;
use App\Models\Bureau;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Formule;
use App\Services\Documents\WordActe;
use App\Support\Actes;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    Centre::current()->update(['nom' => 'CITYWORK', 'representant_legal' => 'Nadia Ben Salah', 'matricule_fiscal' => '1234567/A/M/000', 'adresse' => 'Immeuble Le Prestige, Les Berges du Lac, 1053 Tunis']);

    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil SARL', 'contact' => 'Sami Ben Ali', 'identifiant_fiscal' => '1456789/B/M/000', 'compte_comptable' => '411001']);
    $this->domiciliation = Contrat::factory()->create([
        'client_id' => $this->client->id,
        'formule_id' => Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000, 'periode' => Periode::Mois, 'majoration' => 500, 'reserve_bureau' => false])->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    dossierComplet($this->client->id);
    $this->bureau = Contrat::factory()->create([
        'formule_id' => Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 950_000, 'periode' => Periode::Mois, 'majoration' => 0, 'reserve_bureau' => true])->id,
        'bureau_id' => Bureau::factory()->create(['intitule' => 'Bureau 3'])->id,
        'date_debut' => '2027-02-01', 'date_fin' => '2028-01-31',
    ]);
});

function texteActe(string $type, Contrat $contrat): string
{
    $acte = $type === 'attestation' ? Actes::attestation($contrat) : Actes::contrat($contrat);

    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(view('documents.actes.'.$type, ['acte' => $acte])->render()), ENT_QUOTES, 'UTF-8')));
}

it('intitule le contrat selon la formule : domiciliation ou location d’espace de travail', function () {
    expect(texteActe('contrat', $this->domiciliation))->toContain('Contrat de domiciliation d’entreprise')->toContain('afin que le Client y établisse son siège social');
    expect(texteActe('contrat', $this->bureau))->toContain('Contrat de location d’espace de travail')->toContain('le bureau « Bureau 3 »');
});

it('rédige les huit articles du contrat avec les données du contrat', function () {
    $texte = texteActe('contrat', $this->domiciliation);

    foreach (['Article 1 – Objet', 'Article 2 – Durée', 'Article 3 – Prix et majoration', 'Article 4 – Paiement', 'Article 5 – Obligations du Centre', 'Article 6 – Obligations du Client', 'Article 7 – Résiliation', 'Article 8 – Litiges'] as $article) {
        expect($texte)->toContain($article);
    }
    expect($texte)
        ->toContain('Atlas Conseil SARL')->toContain('MF / CIN : 1456789/B/M/000')->toContain('Représenté par Nadia Ben Salah')
        ->toContain('durée de 12 mois, du 01/01/2027 au 31/12/2027')
        ->toContain('90,000 TND hors taxes')->toContain('107,100 TND toutes taxes comprises')
        ->toContain('majorée de 5 % par an')
        ->toContain('dans un délai de 15 jours')
        ->toContain('préavis de 1 mois')
        ->toContain('tribunaux de Tunis')
        ->toContain('Pour le Centre')->toContain('Pour le Client')->toContain('Lu et approuvé');
});

it('ne mentionne pas de majoration quand la formule n’en a pas', function () {
    expect(texteActe('contrat', $this->bureau))->not->toContain('% par an')->toContain('la redevance applicable est celle prévue au nouveau contrat');
});

it('reprend le prix négocié du contrat', function () {
    $this->domiciliation->update(['prix_mensuel' => Money::ofMillimes(80_000)]);

    expect(texteActe('contrat', $this->domiciliation->fresh()))->toContain('80,000 TND hors taxes');
});

it('atteste la domiciliation pendant la période du contrat, avec cachet et signature', function () {
    $texte = texteActe('attestation', $this->domiciliation);

    expect($texte)->toContain('Attestation de domiciliation')
        ->toContain('Je soussigné(e), Nadia Ben Salah')
        ->toContain('la société Atlas Conseil SARL, MF / CIN 1456789/B/M/000, est domiciliée')
        ->toContain('du 01/01/2027 au 31/12/2027')
        ->toContain('Fait à Tunis, le 10/03/2027')
        ->toContain('Cachet et signature');
});

it('emploie le passé dans l’attestation d’un contrat terminé', function () {
    $this->travelTo(now()->setDate(2028, 2, 1));

    expect(texteActe('attestation', $this->domiciliation))->toContain('a été domiciliée')->not->toContain('est domiciliée');
});

it('télécharge le contrat et l’attestation en PDF et en Word', function () {
    $pdf = $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'contrat', 'format' => 'pdf']));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->headers->get('Content-Disposition'))->toContain('Contrat-411001-2027-01-01.pdf');

    $word = $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'contrat', 'format' => 'docx']));
    $word->assertOk()->assertDownload('Contrat-411001-2027-01-01.docx');
    expect(docxTexte(fichierTelecharge($word)))->toContain('Contrat de domiciliation d’entreprise')->toContain('Article 8 – Litiges')->toContain('tribunaux de Tunis');

    $attestation = $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'attestation', 'format' => 'docx']));
    $attestation->assertOk()->assertDownload('Attestation-domiciliation-411001-2027-03-10.docx');
    expect(docxTexte(fichierTelecharge($attestation)))->toContain('est domiciliée')->toContain('Cachet et signature');
});

it('traduit le modèle HTML en Word sans CSS ni attributs d’accessibilité', function () {
    $html = (new WordActe)->preparer('<style>.x{}</style><table class="acte-sign" role="presentation"><tr><td><p class="acte-muted">A</p></td></tr></table>');

    expect($html)->not->toContain('<style')->not->toContain('role=')->not->toContain('class=')
        ->toContain('<td style="border: 1px #9AA8AE dashed')
        ->toContain('<p style="color: #5B6B72');
});

it('affiche l’aperçu avec l’avertissement juridique et les téléchargements', function () {
    Livewire::test(ContratDocument::class, ['contrat' => $this->domiciliation, 'type' => 'contrat'])
        ->assertSee('Contrat de domiciliation d’entreprise')
        ->assertSee(__('actes.legal_notice'))
        ->assertSeeHtml(e(route('contrats.download', ['contrat' => $this->domiciliation->id, 'type' => 'contrat', 'format' => 'pdf'])))
        ->assertSeeHtml(e(route('contrats.document', ['contrat' => $this->domiciliation->id, 'type' => 'attestation'])));

    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'attestation']))->assertOk()->assertSee('est domiciliée');
    $this->get('/contrats/'.$this->domiciliation->id.'/autre')->assertNotFound();
});

it('donne l’attestation à l’accueil mais réserve le contrat aux personnes qui voient les contrats', function () {
    $this->actingAs(userWithRole(Role::Accueil));

    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'attestation']))->assertOk();
    $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'attestation', 'format' => 'pdf']))->assertOk();
    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'contrat']))->assertForbidden();
    $this->get(route('contrats.download', ['contrat' => $this->domiciliation, 'type' => 'contrat', 'format' => 'docx']))->assertForbidden();

    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('contrats.document', ['contrat' => $this->domiciliation, 'type' => 'contrat']))->assertOk();
});

it('ouvre les documents du contrat depuis la fiche client', function () {
    Livewire::test(ClientShow::class, ['client' => $this->client])
        ->assertSee(__('actes.documents'))
        ->assertSeeHtml(e(route('contrats.document', ['contrat' => $this->domiciliation->id, 'type' => 'contrat'])))
        ->assertSeeHtml(e(route('contrats.document', ['contrat' => $this->domiciliation->id, 'type' => 'attestation'])));
});

it('donne au fichier de l’attestation la date du jour', function () {
    expect(Actes::nomFichier($this->domiciliation, 'attestation', CarbonImmutable::parse('2027-05-02')))->toBe('Attestation-domiciliation-411001-2027-05-02');
});
