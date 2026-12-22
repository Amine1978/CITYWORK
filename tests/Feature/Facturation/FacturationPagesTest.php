<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Livewire\CommandPalette;
use App\Livewire\Factures\FactureIndex;
use App\Livewire\Factures\FactureShow;
use App\Models\Centre;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->facture = factureAbonnement(90_000);
});

it('affiche les pages de facturation à l’administrateur et au comptable', function (Role $role) {
    $this->actingAs(userWithRole($role));

    $this->get(route('factures.index'))->assertOk()->assertSee($this->facture->numero)->assertSee('108,100');
    $this->get(route('factures.show', $this->facture))->assertOk()->assertSee('Facture N° '.$this->facture->numero)->assertSee('Net à payer');
    $this->get(route('devis.index'))->assertOk();
})->with([Role::Admin, Role::Comptable]);

it('ferme la facturation à l’accueil et au portail client', function (Role $role) {
    $this->actingAs(userWithRole($role));

    $this->get(route('factures.index'))->assertForbidden();
    $this->get(route('factures.show', $this->facture))->assertForbidden();
    $this->get(route('devis.index'))->assertForbidden();
})->with([Role::Accueil]);

it('affiche la facture dans les trois modèles, avec le modèle du centre par défaut', function () {
    Centre::current()->update(['modele_facture' => 'moderne']);
    $f = factureAbonnement(80_000);

    Livewire::test(FactureShow::class, ['facture' => $f])->assertSeeHtml('doc--moderne');
    Livewire::withQueryParams(['modele' => 'sobre'])->test(FactureShow::class, ['facture' => $f])->assertSeeHtml('doc--sobre');
    Livewire::test(FactureShow::class, ['facture' => $this->facture])->set('modele', 'classique')->assertSeeHtml('doc--classique');
});

it('présente le pied de facture et le reste à payer', function () {
    app(EnregistrerReglement::class)->handle($this->facture, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Cheque, 'montant' => Money::parse('50'), 'numero' => '0098765', 'banque' => 'BIAT']);

    Livewire::test(FactureShow::class, ['facture' => $this->facture->fresh()])
        ->assertSee(['Total HT', 'TVA 19', 'Total TTC', 'Droit de timbre', 'Net à payer'])
        ->assertSee('17,100')
        ->assertSee('Reste à payer')
        ->assertSee('58,100')
        ->assertSee('N° 0098765');
});

it('montre facturé du mois, impayés et factures à régler sur le tableau de bord', function () {
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Facturé ce mois (TTC)')
        ->assertSee('107,100')
        ->assertSee('Factures à régler')
        ->assertSee($this->facture->numero);
});

it('trouve une facture par son numéro dans la palette', function () {
    Livewire::test(CommandPalette::class)->set('query', 'FA-2027')->assertSee($this->facture->numero);
});

it('liste les factures du client sur sa fiche', function () {
    $this->get(route('clients.show', $this->facture->client_id))->assertOk()
        ->assertSee($this->facture->numero)->assertSee('Reste à payer');
});

it('filtre les factures en retard', function () {
    $this->travelTo(now()->setDate(2027, 4, 1));
    $payee = factureAbonnement(50_000);
    app(EnregistrerReglement::class)->handle($payee, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Especes, 'montant' => $payee->net]);

    Livewire::test(FactureIndex::class)
        ->set('statut', 'retard')
        ->assertSee($this->facture->numero)
        ->assertDontSee($payee->numero);
});
