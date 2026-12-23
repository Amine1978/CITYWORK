<?php

use App\Enums\Creneau;
use App\Enums\Role;
use App\Exceptions\PeriodeIndisponible;
use App\Livewire\Portal\PortalSalles;
use App\Livewire\Salles\SalleIndex;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Services\SallesReunion;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00')); // mercredi
    $this->actingAs(userWithRole(Role::Admin));
    $this->service = app(SallesReunion::class);
    $this->carthage = Salle::query()->create(['nom' => 'Salle Carthage', 'capacite' => 8, 'tarif_demi_journee' => '70', 'tarif_journee' => '120']);
    $this->atlas = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);
    Contrat::factory()->create([
        'client_id' => $this->atlas->id,
        'formule_id' => Formule::factory()->create(['nom' => 'Domiciliation Premium', 'demi_journees_incluses' => 2])->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    $this->nova = Client::factory()->create(['raison_sociale' => 'Nova Digital']);
    $this->d = fn (string $jour) => CarbonImmutable::parse('2027-03-'.$jour);
});

it('réserve chaque jour de la période hors week-end, avec le forfait consommé dans l’ordre', function () {
    $jours = $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('11'), ($this->d)('16'), Creneau::Matin);

    expect($jours->map(fn ($r) => $r->date->format('d'))->all())->toBe(['11', '12', '15', '16']) // 13 et 14 : week-end
        ->and($jours->pluck('groupe')->unique()->count())->toBe(1)
        ->and($jours->first()->groupe)->not->toBeNull()
        ->and($jours->map(fn ($r) => $r->montant_ht->millimes)->all())->toBe([0, 0, 70_000, 70_000])
        ->and($this->service->joursPeriode(($this->d)('13'), ($this->d)('14'), true))->toHaveCount(2);

    // Week-end inclus sur demande ; un seul jour ne forme pas de période.
    $we = $this->service->reserverPeriode($this->carthage, $this->nova, ($this->d)('13'), ($this->d)('14'), Creneau::Journee, weekEnd: true);
    $seul = $this->service->reserverPeriode($this->carthage, $this->nova, ($this->d)('17'), ($this->d)('17'), Creneau::Journee);
    expect($we)->toHaveCount(2)->and($seul->sole()->groupe)->toBeNull();
});

it('consomme le forfait mois par mois sur une période à cheval', function () {
    $jours = $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('30'), CarbonImmutable::parse('2027-04-02'), Creneau::Matin, weekEnd: true);

    // Mars : 2 demi-journées incluses (30, 31) ; avril : 2 de plus (1er, 2).
    expect($jours->map(fn ($r) => $r->demi_journees_incluses)->all())->toBe([1, 1, 1, 1])
        ->and($jours->every(fn ($r) => $r->montant_ht->isZero()))->toBeTrue();
});

it('refuse tout si un jour est pris, en listant les jours en conflit', function () {
    $this->service->reserver($this->carthage, $this->nova, ($this->d)('15'), Creneau::Matin);
    $this->service->reserver($this->carthage, $this->nova, ($this->d)('16'), Creneau::Journee);

    try {
        $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('11'), ($this->d)('18'), Creneau::Journee);
        $this->fail('PeriodeIndisponible attendue');
    } catch (PeriodeIndisponible $e) {
        expect($e->getMessage())->toBe('Salle Carthage n’est pas libre sur toute la période. Déjà réservée : le 15/03/2027 (matin) par Nova Digital, le 16/03/2027 (journée) par Nova Digital. Rien n’a été réservé.')
            ->and($e->datesSeules())->toBe('La salle n’est pas libre sur toute la période (déjà prise le 15/03/2027, 16/03/2027). Choisissez d’autres dates ou une autre salle.');
    }
    expect(ReservationSalle::query()->where('client_id', $this->atlas->id)->count())->toBe(0)
        // L'après-midi reste libre le 15 : la période d'après-midi passe donc… sauf le 16.
        ->and(fn () => $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('15'), ($this->d)('16'), Creneau::ApresMidi))->toThrow(PeriodeIndisponible::class, '16/03/2027')
        ->and(fn () => $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('12'), ($this->d)('11'), Creneau::Matin))->toThrow(DomainException::class, 'postérieure')
        ->and(fn () => $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('13'), ($this->d)('14'), Creneau::Matin))->toThrow(DomainException::class, 'qu’un week-end')
        ->and(fn () => $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('11'), CarbonImmutable::parse('2027-04-11'), Creneau::Matin))->toThrow(DomainException::class, 'au plus 31 jours');
});

it('facture la période en une seule facture, une ligne par jour payant', function () {
    $jours = $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('11'), ($this->d)('16'), Creneau::Journee);
    // Forfait : 2 demi-journées = la 1re journée offerte ; les 3 suivantes à 120.
    expect($jours->map(fn ($r) => $r->montant_ht->millimes)->all())->toBe([0, 120_000, 120_000, 120_000]);

    $facture = $this->service->facturer($jours->last());
    expect($facture->lignes)->toHaveCount(3)
        ->and($facture->lignes->first()->designation)->toBe('Salle de réunion Salle Carthage – 12/03/2027 – journée (8 h – 19 h)')
        ->and($facture->total_ht->millimes)->toBe(360_000)
        ->and($facture->periode_du->toDateString())->toBe('2027-03-12')
        ->and($facture->periode_au->toDateString())->toBe('2027-03-16')
        ->and(ReservationSalle::query()->where('facture_id', $facture->id)->count())->toBe(3)
        ->and(fn () => $this->service->facturer($jours[1]->fresh()))->toThrow(DomainException::class, 'déjà facturée');

    // « Facturer tout » : une seule facture par période, même si plusieurs jours sont passés.
    $autre = $this->service->reserverPeriode($this->carthage, $this->nova, ($this->d)('22'), ($this->d)('24'), Creneau::Matin);
    $this->travelTo(CarbonImmutable::parse('2027-03-25 09:00'));
    expect($this->service->facturerTout(CarbonImmutable::today()))->toHaveCount(1)
        ->and(Facture::query()->count())->toBe(2)
        ->and(ReservationSalle::query()->whereIn('id', $autre->pluck('id'))->whereNull('facture_id')->count())->toBe(0);
});

it('écrit correctement la mention des demi-journées incluses sur la facture', function () {
    $this->service->reserver($this->carthage, $this->atlas, ($this->d)('11'), Creneau::Matin); // 1 incluse
    $journee = $this->service->reserver($this->carthage, $this->atlas, ($this->d)('12'), Creneau::Journee); // 1 incluse sur 2

    expect($this->service->facturer($journee)->lignes->sole()->designation)
        ->toEndWith('— 1 demi-journée incluse au forfait déduite')->not->toContain('{1}');
});

it('annule toute la période ou les jours encore annulables depuis le portail', function () {
    $jours = $this->service->reserverPeriode($this->carthage, $this->atlas, ($this->d)('11'), ($this->d)('12'), Creneau::Matin);
    // Le 11 à 8 h est à moins de 24 h : seul le 12 est annulable par le client.
    expect($this->service->annulerPeriode($jours->first(), parLeClient: true))->toBe(1)
        ->and($jours->first()->fresh()->estAnnulee())->toBeFalse()
        ->and($jours->last()->fresh()->estAnnulee())->toBeTrue()
        ->and(fn () => $this->service->annulerPeriode($jours->first(), parLeClient: true))->toThrow(DomainException::class, '24 h')
        ->and($this->service->annulerPeriode($jours->first()))->toBe(1);

    // Les jours facturés ne sont pas annulés.
    $autre = $this->service->reserverPeriode($this->carthage, $this->nova, ($this->d)('15'), ($this->d)('17'), Creneau::Matin);
    $this->service->facturer($autre->first());
    expect(fn () => $this->service->annulerPeriode($autre->first()))->toThrow(DomainException::class, 'déjà facturée');
});

it('accueil : réserve du … au …, affiche une ligne par période et annule un seul jour', function () {
    $this->service->reserver($this->carthage, $this->nova, ($this->d)('15'), Creneau::Matin);

    $page = Livewire::test(SalleIndex::class)
        ->call('nouvelle', $this->carthage->id, '2027-03-11', 'matin')
        ->set('periode', true)->set('date_fin', '2027-03-16')->set('client_id', (string) $this->atlas->id)
        ->assertSee('4 jours réservés, matin')
        ->assertSee('Déjà réservée : le 15/03/2027 (matin) par Nova Digital')
        ->call('reserver')->assertHasErrors('date_fin')
        ->assertSee('Rien n’a été réservé.'); // le message s'affiche bien dans le tiroir
    expect(ReservationSalle::query()->where('client_id', $this->atlas->id)->count())->toBe(0);

    // Non facturée à la réservation (case décochée), pour pouvoir annuler ensuite.
    $page->set('creneau', 'apres_midi')->set('weekEnd', true)->set('facturerMaintenant', false)->assertSee('6 jours réservés, après-midi')
        ->call('reserver')->assertHasNoErrors()->assertDispatched('toast');
    $jours = ReservationSalle::query()->where('client_id', $this->atlas->id)->orderBy('date')->get();
    expect($jours)->toHaveCount(6)->and($jours->pluck('groupe')->unique())->toHaveCount(1);

    $page->assertSee('Du 11/03/2027 au 16/03/2027')->assertSee('6 jours')
        ->call('confirmerAnnulation', $jours->first()->id)->assertSee('Seulement le 13/03/2027')
        ->set('annulerQuoi', (string) $jours[2]->id)->call('annuler');
    expect($jours[2]->fresh()->estAnnulee())->toBeTrue()
        ->and(ReservationSalle::query()->where('client_id', $this->atlas->id)->confirmees()->count())->toBe(5);

    $page->call('confirmerAnnulation', $jours->first()->id)->set('annulerQuoi', 'periode')->call('annuler')->assertDispatched('toast');
    expect(ReservationSalle::query()->where('client_id', $this->atlas->id)->confirmees()->count())->toBe(0);
});

it('portail : le client réserve une période sans voir les autres clients', function () {
    $this->service->reserver($this->carthage, $this->nova, ($this->d)('16'), Creneau::Matin);
    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->atlas->id]));

    $page = Livewire::test(PortalSalles::class)
        ->set('periode', true)->set('date', '2027-03-11')->set('dateFin', '2027-03-16')->set('creneauPeriode', 'journee')
        ->assertSee('Pas libre sur toute la période.')->assertDontSee('Nova Digital')
        ->set('dateFin', '2027-03-15')->assertSee('3 jours réservés, journée')
        ->call('choisirPeriode', $this->carthage->id)->set('objet', 'Séminaire')->call('reserver')->assertHasNoErrors();

    $jours = ReservationSalle::query()->where('client_id', $this->atlas->id)->orderBy('date')->get();
    expect($jours->map(fn ($r) => $r->date->format('d'))->all())->toBe(['11', '12', '15'])
        ->and($jours->every(fn ($r) => $r->origine === 'portail' && $r->objet === 'Séminaire'))->toBeTrue();
    $page->assertSee('Du 11/03/2027 au 15/03/2027');

    // Conflit apparu entre-temps : message sans le nom de l'autre client.
    $page->set('date', '2027-03-16')->set('dateFin', '2027-03-17')->set('creneauPeriode', 'matin')
        ->call('choisir', $this->carthage->id, 'matin')->call('reserver')
        ->assertHasErrors('creneauChoisi')->assertSee('déjà prise le 16/03/2027')->assertDontSee('Nova Digital');
});
