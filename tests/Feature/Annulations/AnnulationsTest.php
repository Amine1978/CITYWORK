<?php

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Creneau;
use App\Enums\EtatContrat;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutContrat;
use App\Enums\StatutFacture;
use App\Livewire\Bureaux\BureauIndex;
use App\Livewire\Portal\PortalHome;
use App\Livewire\Salles\SalleIndex;
use App\Models\Annulation;
use App\Models\Bureau;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Consommation;
use App\Models\Contrat;
use App\Models\Formule;
use App\Models\Occupation;
use App\Models\Salle;
use App\Services\Annulations;
use App\Services\Consommations;
use App\Services\Reservations;
use App\Services\SallesReunion;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00')); // mercredi
    $this->actingAs(userWithRole(Role::Admin));
    $this->salles = app(SallesReunion::class);
    $this->annulations = app(Annulations::class);
    $this->carthage = Salle::query()->create(['nom' => 'Salle Carthage', 'capacite' => 8, 'tarif_demi_journee' => '70', 'tarif_journee' => '120']);
    $this->nova = Client::factory()->create(['raison_sociale' => 'Nova Digital']);
    $this->bureau = Bureau::query()->create(['intitule' => 'Bureau 3']);
    $this->formule = Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 600_000, 'reserve_bureau' => true]);
});

it('salle : gratuite avant le préavis, 50 % du montant après, réglable dans la fiche du centre', function () {
    $r = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-11'), Creneau::Journee); // jeudi 8 h : dans 22 h

    $devis = $this->annulations->devisSalle(collect([$r]));
    expect($devis->reference->millimes)->toBe(120_000)
        ->and($devis->gratuit)->toBeFalse()
        ->and($devis->frais->millimes)->toBe(60_000)
        ->and($devis->libelle)->toBe('Salle Carthage, 11/03/2027 (journée)');

    Centre::current()->update(['annulation' => ['salle_heures' => 12, 'salle_taux' => 30, 'bureau_jours' => 7, 'bureau_taux' => 100]]);
    expect($this->annulations->devisSalle(collect([$r]))->gratuit)->toBeTrue();
    Centre::current()->update(['annulation' => ['salle_heures' => 48, 'salle_taux' => 30, 'bureau_jours' => 7, 'bureau_taux' => 100]]);
    expect($this->annulations->devisSalle(collect([$r]))->frais->millimes)->toBe(36_000);
});

it('salle : les frais deviennent une consommation facturée avec l’abonnement', function () {
    $contrat = Contrat::factory()->create(['client_id' => $this->nova->id, 'formule_id' => $this->formule->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    $r = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-11'), Creneau::Matin);

    $a = $this->annulations->annulerSalle(collect([$r]));
    expect($r->fresh()->estAnnulee())->toBeTrue()
        ->and($a->regle)->toBe(Annulation::FRAIS)
        ->and($a->frais->millimes)->toBe(35_000)
        ->and($a->consommation->designation)->toBe('Frais d’annulation – Salle Carthage, 11/03/2027 (matin)')
        ->and($a->consommation->facture_id)->toBeNull();

    $facture = app(FacturerAbonnements::class)->facturer($contrat, CarbonImmutable::parse('2027-03-01'));
    expect($facture->lignes->pluck('designation')->last())->toStartWith('Frais d’annulation – Salle Carthage')
        ->and($facture->total_ht->millimes)->toBe(635_000);
});

it('salle : l’accueil peut offrir ou modifier les frais ; le client non', function () {
    $r1 = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-11'), Creneau::Matin);
    $r2 = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-11'), Creneau::ApresMidi);

    expect($this->annulations->annulerSalle(collect([$r1]), Money::zero())->regle)->toBe(Annulation::OFFERT)
        ->and($this->annulations->annulerSalle(collect([$r2]), Money::parse('10'))->frais->millimes)->toBe(10_000)
        ->and(Consommation::query()->count())->toBe(1);

    $r3 = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-12'), Creneau::Matin);
    // Le client ne choisit pas : la règle s'applique (ici, préavis respecté : gratuit).
    expect($this->annulations->annulerSalle(collect([$r3]), Money::parse('99'), parLeClient: true)->regle)->toBe(Annulation::GRATUIT);
});

it('salle déjà facturée : pièce non réglée annulée, pièce réglée bloquante', function () {
    $r = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-15'), Creneau::Journee);
    $piece = $this->salles->facturer($r);

    $a = $this->annulations->annulerSalle(collect([$r]));
    expect($piece->fresh()->statut)->toBe(StatutFacture::Annulee)
        ->and($a->pieces_annulees)->toBe([$piece->numero])
        ->and($a->regle)->toBe(Annulation::GRATUIT);

    $r2 = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-16'), Creneau::Journee);
    $piece2 = $this->salles->facturer($r2);
    app(EnregistrerReglement::class)->handle($piece2, [
        'mode' => ModeReglement::Especes, 'date' => '2027-03-10', 'montant' => Money::parse('10'),
    ]);
    $devis = $this->annulations->devisSalle(collect([$r2->fresh()]));
    expect($devis->possible())->toBeFalse()
        ->and($devis->blocage)->toContain($piece2->numero)
        ->and(fn () => $this->annulations->annulerSalle(collect([$r2->fresh()])))->toThrow(DomainException::class);
});

it('bureau sous contrat à venir : contrat annulé, pièces d’avance annulées, frais d’un mois', function () {
    $contrat = Contrat::factory()->create(['client_id' => $this->nova->id, 'formule_id' => $this->formule->id, 'bureau_id' => $this->bureau->id, 'date_debut' => '2027-03-15', 'date_fin' => '2028-03-14']);
    $o = app(Reservations::class)->reserver($this->bureau, $this->nova, CarbonImmutable::parse('2027-03-15'), CarbonImmutable::parse('2028-03-14'), $contrat);
    $avance = app(FacturerAbonnements::class)->facturerPeriode($contrat, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-05-01'));

    $devis = $this->annulations->devisBureau($o);
    expect($devis->reference->millimes)->toBe(600_000)
        ->and($devis->gratuit)->toBeFalse() // préavis 7 j : gratuit jusqu'au 08/03
        ->and($devis->frais->millimes)->toBe(600_000)
        ->and($devis->pieces->pluck('id')->all())->toBe([$avance->id]);

    $a = $this->annulations->annulerBureau($o, Money::parse('200'));
    $contrat = $contrat->fresh();
    expect(Occupation::query()->find($o->id))->toBeNull()
        ->and($contrat->statut)->toBe(StatutContrat::Annule)
        ->and($contrat->etat())->toBe(EtatContrat::Annule)
        ->and($avance->fresh()->statut)->toBe(StatutFacture::Annulee)
        ->and($a->frais->millimes)->toBe(200_000)
        ->and($a->contrat_id)->toBe($contrat->id)
        // Le contrat annulé n'est plus jamais facturé.
        ->and(app(FacturerAbonnements::class)->aFacturer(CarbonImmutable::parse('2027-04-01'))->pluck('id')->all())->not->toContain($contrat->id);
});

it('bureau : gratuit avec préavis, refusé une fois commencé', function () {
    $o = app(Reservations::class)->reserver($this->bureau, $this->nova, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-04-30'));
    $devis = $this->annulations->devisBureau($o);
    expect($devis->gratuit)->toBeTrue()->and($devis->reference->isZero())->toBeTrue();

    $commence = app(Reservations::class)->reserver($this->bureau, $this->nova, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-20'));
    expect($this->annulations->devisBureau($commence)->blocage)->toBe(__('annulations.errors.bureau_started'));

    $this->annulations->annulerBureau($o);
    expect(Occupation::query()->find($o->id))->toBeNull()
        ->and(Annulation::query()->latest('id')->first()->regle)->toBe(Annulation::GRATUIT);
});

it('interface : l’accueil annule une salle et un bureau avec le choix des frais', function () {
    $r = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-11'), Creneau::Matin);
    Livewire::test(SalleIndex::class)
        ->call('confirmerAnnulation', $r->id)
        ->assertSet('avecFrais', true)->assertSet('fraisMontant', '35,000')
        ->assertSee('Préavis non respecté')
        ->set('fraisMontant', '20')
        ->call('annuler')
        ->assertDispatched('toast');
    expect($r->fresh()->estAnnulee())->toBeTrue()
        ->and(Consommation::query()->sole()->prix_unitaire->millimes)->toBe(20_000);

    $o = app(Reservations::class)->reserver($this->bureau, $this->nova, CarbonImmutable::parse('2027-03-12'), CarbonImmutable::parse('2027-03-31'));
    Livewire::test(BureauIndex::class)
        ->call('confirmAnnulerBureau', $o->id)
        ->set('avecFrais', false)
        ->call('annulerBureau');
    expect(Occupation::query()->find($o->id))->toBeNull()
        ->and(Annulation::query()->latest('id')->first()->regle)->toBe(Annulation::GRATUIT);
});

it('portail : le client annule sa réservation de bureau à venir, règle appliquée', function () {
    $contrat = Contrat::factory()->create(['client_id' => $this->nova->id, 'formule_id' => $this->formule->id, 'bureau_id' => $this->bureau->id, 'date_debut' => '2027-03-14', 'date_fin' => '2028-03-13']);
    $o = app(Reservations::class)->reserver($this->bureau, $this->nova, CarbonImmutable::parse('2027-03-14'), CarbonImmutable::parse('2028-03-13'), $contrat);
    $autre = Client::factory()->create();
    $sienne = app(Reservations::class)->reserver(Bureau::query()->create(['intitule' => 'Bureau 9']), $autre, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-04-30'));

    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->nova->id]));
    Livewire::test(PortalHome::class)
        ->assertSee('Mes réservations de bureau à venir')->assertSee('Bureau 3')->assertDontSee('Bureau 9')
        ->call('demanderAnnulationBureau', $o->id)
        ->assertSee('Des frais d’annulation de')->assertSee('600,000')
        ->call('annulerBureau');

    expect($contrat->fresh()->statut)->toBe(StatutContrat::Annule)
        ->and(Annulation::query()->sole()->par_le_client)->toBeTrue()
        ->and(fn () => Livewire::test(PortalHome::class)->call('demanderAnnulationBureau', $sienne->id))->toThrow(ModelNotFoundException::class);
});

it('libère les consommations de frais si la pièce qui les porte est annulée', function () {
    $r = $this->salles->reserver($this->carthage, $this->nova, CarbonImmutable::parse('2027-03-11'), Creneau::Matin);
    $this->annulations->annulerSalle(collect([$r]));
    $piece = app(Consommations::class)->facturer($this->nova);
    $piece->estMemoire()
        ? app(AnnulerMemoire::class)->handle($piece, 'Test')
        : app(EmettreAvoir::class)->handle($piece, 'Test');
    expect(Consommation::query()->aFacturer()->count())->toBe(1);
});
