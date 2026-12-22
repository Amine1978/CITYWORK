<?php

use App\Actions\Facturation\CreerDevis;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Livewire\Devis\DevisShow;
use App\Livewire\Factures\FactureShow;
use App\Models\Client;
use App\Models\Formule;
use App\Services\Documents\WordPiece;
use App\Services\Documents\WordWriter;
use App\Support\Documents;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'compte_comptable' => '411001']);
    $this->facture = factureAbonnement(90_000, ['client_id' => $client->id]);
});

it('télécharge la facture en PDF, dans le modèle demandé', function () {
    $response = $this->get(route('factures.download', ['facture' => $this->facture, 'format' => 'pdf', 'modele' => 'sobre']));

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain($this->facture->numero.'.pdf');
    expect($response->getContent())->toStartWith('%PDF-');
});

it('produit le PDF à partir du même gabarit que l’aperçu', function () {
    $html = view('documents.pdf', [
        'vue' => 'documents.piece',
        'donnees' => ['doc' => Documents::facture($this->facture)],
        'titre' => 'x',
    ])->render();

    expect($html)->toContain('Facture N° '.$this->facture->numero)
        ->toContain('Net à payer')
        ->toContain(Money::ofMillimes(108_100)->format())
        ->toContain('DejaVu Sans');
});

it('télécharge la facture en Word avec les montants et les coordonnées figées', function () {
    $response = $this->get(route('factures.download', ['facture' => $this->facture, 'format' => 'docx']));

    $response->assertOk()->assertDownload($this->facture->numero.'.docx');
    $texte = docxTexte(fichierTelecharge($response));

    expect($texte)->toContain('Facture N° '.$this->facture->numero)
        ->toContain('Atlas Conseil')
        ->toContain('Compte client : 411001')
        ->toContain('Net à payer 108,100 TND')
        ->toContain('Droit de timbre 1,000 TND');
});

it('reprend les règlements et le reste à payer dans le Word', function () {
    app(EnregistrerReglement::class)->handle($this->facture, ['mode' => ModeReglement::Cheque, 'date' => CarbonImmutable::today(), 'montant' => Money::ofMillimes(50_000), 'numero' => '0045871', 'banque' => 'BIAT']);

    $texte = docxTexte(app(WordWriter::class)->fichier(app(WordPiece::class)->construire(Documents::facture($this->facture->fresh()))));

    expect($texte)->toContain('Chèque')->toContain('0045871')->toContain('Reste à payer 58,100 TND');
});

it('télécharge l’avoir et le devis en PDF et en Word', function () {
    $avoir = app(EmettreAvoir::class)->handle($this->facture, 'Erreur de période');
    $devis = app(CreerDevis::class)->handle(
        $this->facture->client, Formule::factory()->create(), CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-06-30'), 3, Money::ofMillimes(250_000),
    );

    $this->get(route('avoirs.download', ['avoir' => $avoir, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(docxTexte(fichierTelecharge($this->get(route('avoirs.download', ['avoir' => $avoir, 'format' => 'docx'])))))
        ->toContain('Avoir N° '.$avoir->numero)->toContain('Net à déduire');

    $this->get(route('devis.download', ['devis' => $devis, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(docxTexte(fichierTelecharge($this->get(route('devis.download', ['devis' => $devis, 'format' => 'docx'])))))
        ->toContain('Devis N° '.$devis->numero)->toContain('Bon pour accord');
});

it('trace chaque téléchargement dans le journal d’audit', function () {
    $this->get(route('factures.download', ['facture' => $this->facture, 'format' => 'pdf']))->assertOk();

    $log = Activity::query()->where('log_name', 'documents')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->subject_id)->toBe($this->facture->id)
        ->and($log->properties['format'])->toBe('pdf');
});

it('refuse un format inconnu', function () {
    $this->get('/factures/'.$this->facture->id.'/telecharger/odt')->assertNotFound();
});

it('réserve les pièces aux personnes qui voient la facturation', function (Role $role, int $statut) {
    $this->actingAs(userWithRole($role));

    $this->get(route('factures.download', ['facture' => $this->facture, 'format' => 'pdf']))->assertStatus($statut);
})->with([
    'comptable' => [Role::Comptable, 200],
    'accueil' => [Role::Accueil, 403],
]);

it('propose PDF et Word dans le modèle affiché sur la fiche facture et le devis', function () {
    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->set('modele', 'moderne')
        ->assertSeeHtml(e(route('factures.download', ['facture' => $this->facture->id, 'format' => 'pdf', 'modele' => 'moderne'])))
        ->assertSeeHtml(e(route('factures.download', ['facture' => $this->facture->id, 'format' => 'docx', 'modele' => 'moderne'])));

    $devis = app(CreerDevis::class)->handle(
        $this->facture->client, Formule::factory()->create(), CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-04-30'), 1, Money::ofMillimes(100_000),
    );
    Livewire::test(DevisShow::class, ['devis' => $devis])
        ->assertSeeHtml(e(route('devis.download', ['devis' => $devis->id, 'format' => 'pdf'])));
});
