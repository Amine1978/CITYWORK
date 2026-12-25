<?php

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\Creneau;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\TypeFacture;
use App\Livewire\Flex\FlexIndex;
use App\Livewire\Portal\PortalFlex;
use App\Mail\CarnetExpirationMail;
use App\Models\Carnet;
use App\Models\CarnetPassage;
use App\Models\CarnetType;
use App\Models\Client;
use App\Models\Salle;
use App\Services\CarnetsFlex;
use App\Services\SallesReunion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00')); // mercredi
    $this->actingAs(userWithRole(Role::Admin));
    $this->flex = app(CarnetsFlex::class);
    $this->dix = CarnetType::query()->where('nom', 'Carnet 10 journées')->sole();
    $this->vingt = CarnetType::query()->where('nom', 'Carnet 20 journées + salle')->sole();
    $this->client = Client::factory()->create(['raison_sociale' => 'Nova Digital', 'email' => 'nova@example.tn']);
});

function payer(Carnet $carnet): void
{
    $f = $carnet->facture()->firstOrFail();
    app(EnregistrerReglement::class)->handle($f, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Especes, 'montant' => $f->reste()]);
}

it('vend un carnet facturé à l’achat, actif au paiement, valable N mois', function () {
    $carnet = $this->flex->vendre($this->client, $this->vingt);
    $f = $carnet->facture;

    expect($f->type)->toBe(TypeFacture::Carnet)
        ->and($f->total_ht->millimes)->toBe(450_000)
        ->and($f->lignes()->sole()->designation)->toBe('Carnet 20 journées + salle – 20 journées de coworking – validité 6 mois + 4 demi-journées de salle de réunion')
        ->and($carnet->statut())->toBe(Carnet::EN_ATTENTE);

    // Pas de journée sur un carnet non payé.
    expect(fn () => $this->flex->pointer($this->client))->toThrow(DomainException::class, 'Aucun carnet valable');

    payer($carnet);
    $carnet->refresh();
    expect($carnet->active_le->toDateString())->toBe('2027-03-10')
        ->and($carnet->expire_le->toDateString())->toBe('2027-09-09')
        ->and($carnet->statut())->toBe(Carnet::ACTIF)
        ->and($this->flex->solde($this->client, CarbonImmutable::today()))->toBe(['journees' => 20, 'salle' => 4]);

    // Prix et contenu figés : modifier le modèle ne change pas le carnet vendu.
    $this->vingt->update(['journees' => 25, 'prix' => '500']);
    expect($carnet->fresh()->journees)->toBe(20);
});

it('pointe une arrivée, refuse le doublon, réserve une date, respecte la capacité et le premier carnet à expirer', function () {
    $a = $this->flex->vendre($this->client, $this->dix, activer: true);
    $b = $this->flex->vendre($this->client, $this->vingt, activer: true);

    $p = $this->flex->pointer($this->client);
    expect($p->carnet_id)->toBe($a->id) // expire le premier (3 mois)
        ->and($p->arrive_a)->not->toBeNull()
        ->and($a->fresh()->journeesRestantes())->toBe(9);
    expect(fn () => $this->flex->pointer($this->client))->toThrow(DomainException::class, 'déjà pointée');

    // Réservation du portail, puis arrivée pointée le jour même : une seule journée décomptée.
    $demain = CarbonImmutable::parse('2027-03-11');
    $r = $this->flex->reserverJournee($this->client, $demain, 'portail');
    expect($r->arrive_a)->toBeNull();
    expect(fn () => $this->flex->reserverJournee($this->client, $demain, 'portail'))->toThrow(DomainException::class, 'déjà réservée');
    $this->travelTo(CarbonImmutable::parse('2027-03-11 09:30'));
    $this->flex->pointer($this->client);
    expect(CarnetPassage::query()->whereDate('date', '2027-03-11')->count())->toBe(1)
        ->and($r->fresh()->arrive_a)->not->toBeNull();

    // Capacité : 1 place, déjà prise.
    config(['citywork.flex.places' => 1]);
    $autre = Client::factory()->create();
    $this->flex->vendre($autre, $this->dix, offert: true);
    expect(fn () => $this->flex->pointer($autre))->toThrow(DomainException::class, 'complet');
    expect(fn () => $this->flex->reserverJournee($autre, CarbonImmutable::parse('2027-03-01')))->toThrow(DomainException::class, 'date à venir');

    // Carnet épuisé puis expiré : plus de journée.
    $c = Carnet::query()->whereKey($a->id)->firstOrFail();
    expect($c->statut())->toBe(Carnet::ACTIF);
    $this->travelTo(CarbonImmutable::parse('2027-06-10 09:00'));
    expect($c->fresh()->statut())->toBe(Carnet::EXPIRE)
        ->and($b->fresh()->statut())->toBe(Carnet::ACTIF);
});

it('déduit les demi-journées de salle du carnet après le forfait, et les rend à l’annulation', function () {
    $salle = Salle::query()->create(['nom' => 'Salle Carthage', 'capacite' => 8, 'tarif_demi_journee' => '70', 'tarif_journee' => '120']);
    $carnet = $this->flex->vendre($this->client, $this->vingt, activer: true);
    $salles = app(SallesReunion::class);

    $tarif = $salles->tarif($salle, $this->client, CarbonImmutable::parse('2027-03-12'), Creneau::Journee);
    expect($tarif['carnet'])->toBe(2)->and($tarif['montant']->isZero())->toBeTrue();

    $r = $salles->reserver($salle, $this->client, CarbonImmutable::parse('2027-03-12'), Creneau::Journee);
    expect($r->demi_journees_carnet)->toBe(2)->and($r->montant_ht->isZero())->toBeTrue()
        ->and($carnet->fresh()->salleRestantes())->toBe(2);

    // Période : 3 jours d'après-midi, 2 couverts par le carnet, le 3e payant.
    $jours = $salles->reserverPeriode($salle, $this->client, CarbonImmutable::parse('2027-03-15'), CarbonImmutable::parse('2027-03-17'), Creneau::ApresMidi);
    expect($jours->pluck('demi_journees_carnet')->all())->toBe([1, 1, 0])
        ->and($jours->last()->montant_ht->millimes)->toBe(70_000)
        ->and($carnet->fresh()->salleRestantes())->toBe(0);

    // Facture de la journée payante : la mention du carnet n'apparaît que sur les jours couverts.
    $f = $salles->facturer($jours->last());
    expect($f->lignes()->sole()->designation)->not->toContain('carnet');

    // Annulation : le crédit revient au carnet.
    $salles->annuler($r);
    expect($carnet->fresh()->salleRestantes())->toBe(2)
        ->and(CarnetPassage::query()->where('reservation_salle_id', $r->id)->sole()->annule_le)->not->toBeNull();
    expect(fn () => $this->flex->annulerPassage(CarnetPassage::query()->where('reservation_salle_id', $jours->first()->id)->sole()))
        ->toThrow(DomainException::class, 'réservation de salle');
});

it('annule le carnet avec sa pièce, prolonge, et rappelle avant l’expiration', function () {
    Mail::fake();
    $carnet = $this->flex->vendre($this->client, $this->dix, activer: true);
    $resa = $this->flex->reserverJournee($this->client, CarbonImmutable::parse('2027-03-20'));

    $piece = $carnet->facture;
    $piece->estMemoire() ? app(AnnulerMemoire::class)->handle($piece, 'Erreur de client') : app(EmettreAvoir::class)->handle($piece, 'Erreur de client');
    expect($carnet->fresh()->statut())->toBe(Carnet::ANNULE)->and($resa->fresh()->annule_le)->not->toBeNull();

    $c = $this->flex->vendre($this->client, $this->dix, activer: true); // expire le 09/06/2027
    expect(fn () => $this->flex->prolonger($c, CarbonImmutable::parse('2027-06-01')))->toThrow(DomainException::class, 'après le 09/06/2027');
    $this->flex->prolonger($c, CarbonImmutable::parse('2027-06-30'));
    expect($c->fresh()->expire_le->toDateString())->toBe('2027-06-30');

    $this->travelTo(CarbonImmutable::parse('2027-06-16 08:00'));
    expect($this->flex->rappels())->toBe(['rappels' => 1, 'ignores' => 0]);
    Mail::assertSent(CarnetExpirationMail::class, fn ($m) => $m->hasTo('nova@example.tn'));
    expect($this->flex->rappels())->toBe(['rappels' => 0, 'ignores' => 0]); // un seul rappel
    $this->artisan('citywork:carnets')->assertSuccessful();
});

it('écran : vente, pointage, prolongation et modèles selon les droits', function () {
    $accueil = userWithRole(Role::Accueil);
    $comptable = userWithRole(Role::Comptable);

    // L'admin vend et active.
    Livewire::test(FlexIndex::class)
        ->call('nouvelleVente', $this->client->id)
        ->set('venteType', (string) $this->dix->id)->set('activer', true)
        ->call('vendre')->assertHasNoErrors()->assertSet('onglet', 'carnets')
        ->assertSee('Carnet 10 journées')->assertSee('10 / 10');

    // L'accueil pointe, ne vend pas.
    $this->actingAs($accueil);
    $this->get(route('flex.index'))->assertOk()->assertSee('Pointer l’arrivée');
    Livewire::test(FlexIndex::class)
        ->set('pointageClient', (string) $this->client->id)->call('pointer')->assertHasNoErrors()
        ->assertSee('Nova Digital')->assertSee('Arrivé à 09:00')
        ->call('nouvelleVente')->assertForbidden();
    expect(Carnet::query()->sole()->journeesRestantes())->toBe(9);

    // Le comptable consulte, sans pointer.
    $this->actingAs($comptable);
    $this->get(route('flex.index'))->assertOk()->assertDontSee('Pointer ou réserver');
    $this->get(route('flex.index', ['onglet' => 'carnets']))->assertOk()->assertSee('Nova Digital');

    // Modèles (admin).
    $this->actingAs(userWithRole(Role::Admin));
    Livewire::test(FlexIndex::class, ['onglet' => 'modeles'])
        ->call('nouveauType')->set('nom', 'Carnet 5 journées')->set('journees', '5')->set('prix', '140')->set('validiteMois', '2')
        ->call('enregistrerType')->assertHasNoErrors()
        ->call('supprimerType', $this->dix->id);
    expect(CarnetType::query()->where('nom', 'Carnet 5 journées')->sole()->prix->millimes)->toBe(140_000)
        ->and($this->dix->fresh())->not->toBeNull(); // déjà vendu : non supprimé

    $carnet = Carnet::query()->sole();
    Livewire::test(FlexIndex::class)->call('demanderProlongation', $carnet->id)->set('jusquAu', '2027-07-31')->call('prolonger')->assertHasNoErrors();
    expect($carnet->fresh()->expire_le->toDateString())->toBe('2027-07-31');
});

it('portail : soldes, réservation et annulation d’une journée, isolation des données', function () {
    $carnet = $this->flex->vendre($this->client, $this->vingt);
    $autre = Client::factory()->create();
    $this->flex->vendre($autre, $this->dix, offert: true);
    $passageAutre = $this->flex->reserverJournee($autre, CarbonImmutable::parse('2027-03-12'));

    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->client->id]));
    $this->get(route('portal.flex'))->assertOk()->assertSee('Carnet 20 journées + salle')
        ->assertSee('En attente de paiement')->assertDontSee('Carnet 10 journées');

    payer($carnet);
    Livewire::test(PortalFlex::class)
        ->set('date', '2027-03-11')->call('reserver')->assertHasNoErrors()
        ->assertSee('19 journées restantes')->assertSee('Jeudi 11/03/2027');

    $passage = CarnetPassage::query()->sole();
    Livewire::test(PortalFlex::class)->call('annuler', $passage->id);
    expect($passage->fresh()->annule_le)->not->toBeNull()->and($carnet->fresh()->journeesRestantes())->toBe(20);

    expect(fn () => Livewire::test(PortalFlex::class)->call('annuler', $passageAutre->id))->toThrow(ModelNotFoundException::class);
});
