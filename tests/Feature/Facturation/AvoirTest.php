<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Livewire\Factures\FactureShow;
use App\Models\Avoir;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->facture = factureAbonnement(90_000);
});

it('annule une facture par un avoir du même montant', function () {
    $a = app(EmettreAvoir::class)->handle($this->facture, 'Erreur de formule');
    $f = $this->facture->fresh();

    expect($a->numero)->toBe('AV-2027-0001')
        ->and($a->net->millimes)->toBe(108_100)
        ->and($a->total_ht->millimes)->toBe(90_000)
        ->and($a->tva->millimes)->toBe(17_100)
        ->and($f->statut)->toBe(StatutFacture::Annulee)
        ->and($f->mois_actif)->toBeNull()
        ->and($f->total_ht->millimes)->toBe(90_000)
        ->and($f->reste()->isZero())->toBeTrue();
});

it('refuse d’annuler une facture déjà réglée en partie ou déjà annulée', function () {
    app(EnregistrerReglement::class)->handle($this->facture, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('10')]);
    expect(fn () => app(EmettreAvoir::class)->handle($this->facture, 'Erreur'))->toThrow(DomainException::class);

    $autre = factureAbonnement();
    app(EmettreAvoir::class)->handle($autre, 'Erreur');
    expect(fn () => app(EmettreAvoir::class)->handle($autre, 'Encore'))->toThrow(DomainException::class);
    expect(Avoir::query()->count())->toBe(1);
});

it('émet l’avoir depuis la fiche facture avec un motif obligatoire', function () {
    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->call('confirmCancel')
        ->call('cancel')
        ->assertHasErrors(['motif' => 'required'])
        ->set('motif', 'Doublon de facturation')
        ->call('cancel')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect($this->facture->fresh()->statut)->toBe(StatutFacture::Annulee)
        ->and(Avoir::query()->value('motif'))->toBe('Doublon de facturation');

    Livewire::withQueryParams(['piece' => 'avoir'])->test(FactureShow::class, ['facture' => $this->facture->fresh()])
        ->assertSee('Avoir N° AV-2027-0001')
        ->assertSee('Annule la facture '.$this->facture->numero);
});

it('rend un avoir immuable', function () {
    $a = app(EmettreAvoir::class)->handle($this->facture, 'Erreur');

    expect(fn () => $a->update(['motif' => 'Autre']))->toThrow(LogicException::class)
        ->and(fn () => $a->delete())->toThrow(LogicException::class);
});
