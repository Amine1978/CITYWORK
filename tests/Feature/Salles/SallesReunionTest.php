<?php

use App\Actions\Clients\SupprimerClient;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Creneau;
use App\Enums\Role;
use App\Enums\TypeFacture;
use App\Exceptions\SalleIndisponible;
use App\Livewire\Portal\PortalSalles;
use App\Livewire\Salles\SalleIndex;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Services\SallesReunion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00')); // mercredi
    $this->actingAs(userWithRole(Role::Admin));
    $this->service = app(SallesReunion::class);
    $this->carthage = Salle::query()->create(['nom' => 'Salle Carthage', 'capacite' => 8, 'tarif_demi_journee' => '70', 'tarif_journee' => '120']);
    $this->medina = Salle::query()->create(['nom' => 'Salle Médina', 'capacite' => 4, 'tarif_demi_journee' => '45', 'tarif_journee' => '80']);
    $this->premium = Formule::factory()->create(['nom' => 'Domiciliation Premium', 'prix' => 100_000, 'demi_journees_incluses' => 2]);
    $this->atlas = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);
    $this->contrat = Contrat::factory()->create(['client_id' => $this->atlas->id, 'formule_id' => $this->premium->id]);
    $this->nova = Client::factory()->create(['raison_sociale' => 'Nova Digital']);
    $this->jeudi = CarbonImmutable::parse('2027-03-11');
});

it('refuse un chevauchement en nommant le client, et accepte matin puis après-midi', function () {
    $this->service->reserver($this->carthage, $this->nova, $this->jeudi, Creneau::Matin);

    expect(fn () => $this->service->reserver($this->carthage, $this->atlas, $this->jeudi, Creneau::Journee))
        ->toThrow(SalleIndisponible::class, 'Salle Carthage est déjà réservée par Nova Digital le 11/03/2027 (matin).');

    $this->service->reserver($this->carthage, $this->atlas, $this->jeudi, Creneau::ApresMidi);
    $this->service->reserver($this->medina, $this->atlas, $this->jeudi, Creneau::Journee); // autre salle
    expect(fn () => $this->service->reserver($this->medina, $this->nova, $this->jeudi, Creneau::ApresMidi))->toThrow(SalleIndisponible::class);

    // Une réservation annulée libère le créneau.
    $r = ReservationSalle::query()->where('salle_id', $this->medina->id)->first();
    $this->service->annuler($r);
    expect($this->service->reserver($this->medina, $this->nova, $this->jeudi, Creneau::ApresMidi)->id)->toBeInt()
        ->and($this->service->creneauxLibres($this->medina, $this->jeudi))->toBe([Creneau::Matin]);
});

it('refuse le passé, un créneau commencé, la capacité dépassée et une salle fermée', function () {
    $aujourdhui = CarbonImmutable::parse('2027-03-10');

    expect(fn () => $this->service->reserver($this->carthage, $this->atlas, $aujourdhui, Creneau::Matin))->toThrow(DomainException::class, 'déjà commencé')
        ->and($this->service->reserver($this->carthage, $this->atlas, $aujourdhui, Creneau::ApresMidi)->id)->toBeInt()
        ->and(fn () => $this->service->reserver($this->medina, $this->atlas, $this->jeudi, Creneau::Matin, ['participants' => 6]))->toThrow(DomainException::class, 'au plus 4 personnes');

    $this->medina->update(['active' => false]);
    expect(fn () => $this->service->reserver($this->medina->fresh(), $this->atlas, $this->jeudi, Creneau::Matin))->toThrow(DomainException::class, 'fermée');
});

it('décompte les demi-journées incluses de la formule, par mois', function () {
    $matin = $this->service->reserver($this->carthage, $this->atlas, $this->jeudi, Creneau::Matin);
    $journee = $this->service->reserver($this->carthage, $this->atlas, $this->jeudi->addDay(), Creneau::Journee);
    $troisieme = $this->service->reserver($this->medina, $this->atlas, $this->jeudi->addDays(5), Creneau::Matin);
    $avril = $this->service->reserver($this->carthage, $this->atlas, CarbonImmutable::parse('2027-04-06'), Creneau::Journee);

    expect([$matin->demi_journees_incluses, $matin->montant_ht->millimes])->toBe([1, 0])
        ->and([$journee->demi_journees_incluses, $journee->montant_ht->millimes])->toBe([1, 50_000]) // 120 − 70
        ->and([$troisieme->demi_journees_incluses, $troisieme->montant_ht->millimes])->toBe([0, 45_000])
        ->and([$avril->demi_journees_incluses, $avril->montant_ht->millimes])->toBe([2, 0])
        ->and($this->service->forfait($this->atlas, $this->jeudi))->toBe(['incluses' => 2, 'utilisees' => 2, 'restantes' => 0]);

    // L'annulation rend la demi-journée au forfait.
    $this->service->annuler($matin);
    expect($this->service->forfait($this->atlas, $this->jeudi)['restantes'])->toBe(1)
        ->and($this->service->tarif($this->medina, $this->nova, $this->jeudi, Creneau::Matin)['montant']->millimes)->toBe(45_000); // sans formule
});

it('facture une réservation une seule fois, hors abonnement du mois', function () {
    $r = $this->service->reserver($this->carthage, $this->nova, $this->jeudi, Creneau::Journee, ['objet' => 'Atelier']);
    $facture = $this->service->facturer($r);

    expect($facture->type)->toBe(TypeFacture::Salle)
        ->and($facture->numero)->toBe('FA-2027-0001')
        ->and($facture->total_ht->millimes)->toBe(120_000)
        ->and($facture->tva->millimes)->toBe(22_800)
        ->and($facture->net->millimes)->toBe(143_800)
        ->and($facture->lignes->first()->designation)->toBe('Salle de réunion Salle Carthage – 11/03/2027 – journée (8 h – 19 h)')
        ->and($r->fresh()->facture_id)->toBe($facture->id)
        ->and(fn () => $this->service->facturer($r->fresh()))->toThrow(DomainException::class, 'déjà facturée')
        ->and(fn () => $this->service->annuler($r->fresh()))->toThrow(DomainException::class, 'avoir');

    // La facture de salle ne bloque pas l'abonnement du mois.
    $abonnement = app(FacturerAbonnements::class)->facturer($this->contrat, today());
    expect($abonnement->type)->toBe(TypeFacture::Abonnement);

    // Réservation incluse : rien à facturer.
    $incluse = $this->service->reserver($this->medina, $this->atlas, $this->jeudi, Creneau::Matin);
    expect($incluse->montant_ht->isZero())->toBeTrue()
        ->and(fn () => $this->service->facturer($incluse))->toThrow(DomainException::class, 'pas à facturer');
});

it('facture en lot les réservations payantes passées ou du jour', function () {
    $passee = $this->service->reserver($this->carthage, $this->nova, $this->jeudi, Creneau::Matin);
    $future = $this->service->reserver($this->carthage, $this->nova, $this->jeudi->addWeek(), Creneau::Matin);
    $this->travelTo(CarbonImmutable::parse('2027-03-12 18:00'));

    $factures = $this->service->facturerTout(CarbonImmutable::today());
    expect($factures)->toHaveCount(1)
        ->and($passee->fresh()->facture_id)->not->toBeNull()
        ->and($future->fresh()->facture_id)->toBeNull();
});

it('réserve depuis le planning pour un visiteur passager avec un compte 411', function () {
    Livewire::test(SalleIndex::class)
        ->assertOk()->assertSee('Salle Carthage')
        ->call('nouvelle', $this->carthage->id, '2027-03-11', 'apres_midi')
        ->set('passager', true)
        ->set('nouveau.raison_sociale', 'Hamza Riahi')->set('nouveau.telephone', '+216 98 123 456')
        ->set('objet', 'Formation')->set('participants', '6')
        ->call('reserver')->assertHasNoErrors()
        ->assertSee('Hamza Riahi')
        ->call('nouvelle', $this->carthage->id, '2027-03-11', 'journee')
        ->set('client_id', (string) $this->atlas->id)
        ->call('reserver')->assertHasErrors('creneau');

    $passager = Client::query()->where('raison_sociale', 'Hamza Riahi')->firstOrFail();
    expect($passager->passager)->toBeTrue()
        ->and($passager->compte_comptable)->toStartWith('411')
        ->and($passager->contrats()->count())->toBe(0)
        ->and(ReservationSalle::query()->where('client_id', $passager->id)->first()->montant_ht->millimes)->toBe(70_000);
});

it('gère les salles (admin) et empêche de supprimer une salle réservée', function () {
    $this->service->reserver($this->medina, $this->nova, $this->jeudi, Creneau::Matin);

    Livewire::test(SalleIndex::class)
        ->call('editerSalle')
        ->set('salleForm.nom', 'Salle Hannibal')->set('salleForm.capacite', '12')
        ->set('salleForm.tarif_demi_journee', '90,500')->set('salleForm.tarif_journee', '160')
        ->call('enregistrerSalle')->assertHasNoErrors()
        ->call('editerSalle', $this->medina->id)->set('salleForm.nom', 'Salle Carthage')->call('enregistrerSalle')->assertHasErrors('salleForm.nom')
        ->call('supprimerSalle', $this->medina->id);

    expect(Salle::query()->where('nom', 'Salle Hannibal')->first()->tarif_demi_journee->millimes)->toBe(90_500)
        ->and(Salle::query()->find($this->medina->id))->not->toBeNull();
});

it('laisse l’accueil réserver sans facturer, et le comptable seulement consulter', function () {
    $r = $this->service->reserver($this->medina, $this->nova, $this->jeudi, Creneau::Matin);

    $this->actingAs(userWithRole(Role::Accueil));
    Livewire::test(SalleIndex::class)->call('nouvelle')->assertOk()
        ->call('facturer', $r->id)->assertForbidden();
    Livewire::test(SalleIndex::class)->call('editerSalle')->assertForbidden();

    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('salles.index'))->assertOk();
    Livewire::test(SalleIndex::class)->call('nouvelle')->assertForbidden();
});

it('portail : le client réserve, voit le tarif après forfait et n’accède qu’à ses réservations', function () {
    $autre = $this->service->reserver($this->carthage, $this->nova, $this->jeudi, Creneau::Matin, ['objet' => 'Secret']);
    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->atlas->id]));

    Livewire::test(PortalSalles::class)
        ->set('date', '2027-03-11')
        ->assertDontSee('Nova Digital')->assertDontSee('Secret')
        ->assertSee('Inclus au forfait')
        ->call('choisir', $this->carthage->id, 'journee')->call('reserver')->assertHasErrors('creneauChoisi')
        ->call('choisir', $this->carthage->id, 'apres_midi')->set('objet', 'Assemblée')->call('reserver')->assertHasNoErrors()
        ->assertSee('Mes réservations');

    $mienne = ReservationSalle::query()->where('client_id', $this->atlas->id)->firstOrFail();
    expect($mienne->origine)->toBe('portail')
        ->and($mienne->montant_ht->isZero())->toBeTrue()
        ->and(ReservationSalle::query()->pluck('id')->all())->toBe([$mienne->id]) // scope du portail
        ->and(fn () => Livewire::test(PortalSalles::class)->call('annuler', $autre->id))->toThrow(ModelNotFoundException::class);
});

it('portail : annulation sans frais jusqu’à 24 h avant, avec frais ensuite, jamais après le début', function () {
    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->nova->id]));
    $proche = $this->service->reserver($this->carthage, $this->nova, $this->jeudi, Creneau::Matin);          // jeudi 8 h : dans 22 h
    $loin = $this->service->reserver($this->carthage, $this->nova, $this->jeudi, Creneau::ApresMidi);        // jeudi 14 h : dans 28 h

    Livewire::test(PortalSalles::class)
        ->call('demanderAnnulation', $proche->id)
        ->assertSee('Des frais d’annulation de')->assertSee('35,000')
        ->call('annuler', $proche->id)
        ->call('demanderAnnulation', $loin->id)
        ->assertSee('Annulation sans frais')
        ->call('annuler', $loin->id);

    expect($proche->fresh()->estAnnulee())->toBeTrue()
        ->and($loin->fresh()->estAnnulee())->toBeTrue()
        ->and(Consommation::query()->where('client_id', $this->nova->id)->sole()->prix_unitaire->millimes)->toBe(35_000);

    // Créneau commencé : plus annulable par le client.
    $this->travelTo(CarbonImmutable::parse('2027-03-11 09:00'));
    $commence = ReservationSalle::query()->withoutGlobalScopes()->create([
        'salle_id' => $this->medina->id, 'client_id' => $this->nova->id, 'date' => '2027-03-11', 'creneau' => 'matin',
        'prix_ht' => 45_000, 'montant_ht' => 45_000,
    ]);
    expect(auth()->user()->can('annuler', $commence))->toBeFalse();
});

it('supprime les réservations de salle avec un client sans facture', function () {
    $passager = Client::factory()->create(['passager' => true]);
    $this->service->reserver($this->medina, $passager, $this->jeudi, Creneau::Matin);

    app(SupprimerClient::class)->handle($passager);
    expect(Client::query()->find($passager->id))->toBeNull()
        ->and(ReservationSalle::query()->count())->toBe(0)
        ->and(Facture::query()->count())->toBe(0);
});
