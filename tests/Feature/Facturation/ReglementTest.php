<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\SupprimerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Livewire\Factures\FactureShow;
use App\Models\Facture;
use App\Models\Reglement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
    $this->regler = app(EnregistrerReglement::class);
    $this->facture = factureAbonnement(90_000); // Net à payer : 108,100
});

function reglement(string $montant, ModeReglement $mode = ModeReglement::Virement, array $extra = []): array
{
    return ['date' => CarbonImmutable::today(), 'mode' => $mode, 'montant' => Money::parse($montant)] + $extra;
}

it('passe de « à payer » à « partiel » puis « payée »', function () {
    $this->regler->handle($this->facture, reglement('50'));
    $f = $this->facture->fresh();
    expect($f->statut)->toBe(StatutFacture::Partiel)
        ->and($f->montant_regle->millimes)->toBe(50_000)
        ->and($f->reste()->millimes)->toBe(58_100)
        ->and($f->statutLabel())->toContain('reste 58,100');

    $this->regler->handle($f, reglement('58,1', ModeReglement::Especes));
    $f->refresh();
    expect($f->statut)->toBe(StatutFacture::Payee)
        ->and($f->reste()->isZero())->toBeTrue()
        ->and($f->reglements)->toHaveCount(2);
});

it('refuse un montant supérieur au reste à payer', function () {
    $this->regler->handle($this->facture, reglement('100'));

    expect(fn () => $this->regler->handle($this->facture, reglement('8,101')))->toThrow(DomainException::class, '8,100');
    expect(Reglement::query()->count())->toBe(1);
});

it('refuse un règlement sur une facture payée ou annulée', function () {
    $this->regler->handle($this->facture, reglement('108,1'));
    expect(fn () => $this->regler->handle($this->facture, reglement('1')))->toThrow(DomainException::class);

    $autre = factureAbonnement();
    app(EmettreAvoir::class)->handle($autre, 'Erreur');
    expect(fn () => $this->regler->handle($autre, reglement('1')))->toThrow(DomainException::class);
});

it('recalcule le statut quand on supprime un règlement', function () {
    $r = $this->regler->handle($this->facture, reglement('108,1'));
    expect($this->facture->fresh()->statut)->toBe(StatutFacture::Payee);

    app(SupprimerReglement::class)->handle($r);

    expect($this->facture->fresh()->statut)->toBe(StatutFacture::APayer)
        ->and($this->facture->fresh()->montant_regle->isZero())->toBeTrue();
});

it('ne supprime pas un règlement rapproché', function () {
    $r = $this->regler->handle($this->facture, reglement('108,1', ModeReglement::Cheque, ['numero' => '1234567', 'rapproche_le' => CarbonImmutable::today()]));

    expect(fn () => app(SupprimerReglement::class)->handle($r))->toThrow(DomainException::class);
    expect(Reglement::query()->count())->toBe(1);
});

it('ne garde numéro, banque et échéance que pour les chèques et traites', function () {
    $r = $this->regler->handle($this->facture, reglement('10', ModeReglement::Virement, ['numero' => '999', 'banque' => 'BIAT']));
    expect($r->numero)->toBeNull()->and($r->banque)->toBeNull();

    $t = $this->regler->handle($this->facture, reglement('10', ModeReglement::Traite, ['numero' => '0042', 'banque' => 'STB', 'echeance' => CarbonImmutable::parse('2027-04-30')]));
    expect($t->numero)->toBe('0042')->and($t->echeance->toDateString())->toBe('2027-04-30');
});

it('enregistre un règlement par chèque depuis la fiche facture', function () {
    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->call('openPayment')
        ->assertSet('reglement.montant', '108,100')
        ->set('reglement.mode', 'cheque')
        ->set('reglement.montant', '60')
        ->call('savePayment')
        ->assertHasErrors(['reglement.numero' => 'required'])
        ->set('reglement.numero', '0012345')
        ->set('reglement.banque', 'BIAT')
        ->call('savePayment')
        ->assertHasNoErrors()
        ->assertSet('showPaymentDrawer', false)
        ->assertDispatched('toast');

    $r = Reglement::query()->firstOrFail();
    expect($r->mode)->toBe(ModeReglement::Cheque)
        ->and($r->numero)->toBe('0012345')
        ->and($r->montant->millimes)->toBe(60_000)
        ->and($this->facture->fresh()->statut)->toBe(StatutFacture::Partiel);
});

it('valide la traite, la date et le montant dans le formulaire', function () {
    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->call('openPayment')
        ->set('reglement.mode', 'traite')
        ->set('reglement.numero', 'T-1')
        ->set('reglement.date', '2027-03-11')
        ->set('reglement.montant', '200')
        ->call('savePayment')
        ->assertHasErrors(['reglement.echeance', 'reglement.date', 'reglement.montant']);

    expect(Reglement::query()->count())->toBe(0);
});

it('ouvre le tiroir de règlement depuis le lien « Régler »', function () {
    Livewire::withQueryParams(['regler' => 1])->test(FactureShow::class, ['facture' => $this->facture])
        ->assertSet('showPaymentDrawer', true)
        ->assertSet('reglement.montant', '108,100');
});

it('supprime un règlement depuis la fiche facture', function () {
    $r = $this->regler->handle($this->facture, reglement('108,1'));

    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->call('confirmDeletePayment', $r->id)
        ->assertSet('showDeletePaymentModal', true)
        ->call('deletePayment')
        ->assertDispatched('toast');

    expect(Reglement::query()->count())->toBe(0)
        ->and($this->facture->fresh()->statut)->toBe(StatutFacture::APayer);
});

it('laisse le comptable enregistrer des règlements mais pas annuler', function () {
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(FactureShow::class, ['facture' => $this->facture])
        ->call('openPayment')
        ->set('reglement.mode', 'especes')
        ->call('savePayment')
        ->assertHasNoErrors()
        ->call('confirmCancel')
        ->assertForbidden();

    expect($this->facture->fresh()->statut)->toBe(StatutFacture::Payee);
});

it('signale les factures en retard après l’échéance', function () {
    expect($this->facture->estEnRetard())->toBeFalse();

    $this->travelTo(now()->setDate(2027, 3, 28));
    $f = $this->facture->fresh();

    expect($f->estEnRetard())->toBeTrue()
        ->and($f->joursDeRetard())->toBe(3)
        ->and($f->statutLabel())->toBe('En retard de 3 jours')
        ->and(Facture::query()->enRetard()->count())->toBe(1);
});
