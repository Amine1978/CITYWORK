<?php

use App\Actions\Facturation\EditerFacture;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Creneau;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Livewire\Bureaux\BureauIndex;
use App\Livewire\Clients\ClientIndex;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Salles\SalleIndex;
use App\Models\Bureau;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Occupation;
use App\Models\ReservationSalle;
use App\Models\Salle;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Admin));
    Centre::current()->update(['facturation_memoire' => true]);
    $this->solder = function (Facture $f): Facture {
        app(EnregistrerReglement::class)->handle($f, ['mode' => ModeReglement::Especes, 'date' => CarbonImmutable::today(), 'montant' => $f->reste()]);

        return app(EditerFacture::class)->handle($f->fresh());
    };
});

it('salle : mémoire émis d’office, « À facturer » + MR jusqu’à l’édition de la facture', function () {
    $salle = Salle::query()->create(['nom' => 'Salle Carthage', 'capacite' => 8, 'tarif_demi_journee' => '70', 'tarif_journee' => '120']);
    $nova = Client::factory()->create(['raison_sociale' => 'Nova Digital']);
    $atlas = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);

    $page = Livewire::test(SalleIndex::class)
        ->call('nouvelle', $salle->id, '2027-03-25', Creneau::Journee->value)
        ->assertSet('facturerMaintenant', true)
        ->set('client_id', (string) $nova->id)->call('reserver')->assertHasNoErrors()
        // Case décochée : rien n'est émis.
        ->call('nouvelle', $salle->id, '2027-03-26', Creneau::Journee->value)
        ->set('client_id', (string) $atlas->id)->set('facturerMaintenant', false)->call('reserver')->assertHasNoErrors();

    $memoire = ReservationSalle::query()->where('client_id', $nova->id)->firstOrFail()->facture;
    expect($memoire->numero)->toBe('MR-2027-0001')
        ->and(ReservationSalle::query()->where('client_id', $atlas->id)->value('facture_id'))->toBeNull();

    $statut = fn () => Livewire::test(SalleIndex::class); // filtre par défaut : à venir
    $statut()->assertSeeInOrder(['Nova Digital', 'À facturer', 'MR-2027-0001', 'Atlas Conseil', 'À facturer']);

    $facture = ($this->solder)($memoire);
    $statut()->assertSeeInOrder(['Nova Digital', $facture->numero, 'Atlas Conseil', 'À facturer'])
        ->assertDontSee('MR-2027-0001');
});

it('bureau : statut de facturation du mois dans la liste des réservations', function () {
    $bureau = Bureau::factory()->create(['intitule' => 'Bureau 12']);
    $formule = Formule::factory()->avecBureau()->create(['nom' => 'Bureau privé', 'prix' => 950_000]);

    // Création d'un client avec bureau : « Facturer maintenant » coché d'office.
    $creation = Livewire::test(ClientIndex::class)->call('create')
        ->set('form.raison_sociale', 'Lac Ventures')
        ->set('contrat.formule_id', (string) $formule->id)->set('contrat.date_debut', '2027-03-01')->set('contrat.date_fin', '2028-02-29')
        ->assertSet('facturerMaintenant', false)
        ->set('contrat.bureau_id', (string) $bureau->id)->assertSet('facturerMaintenant', true)
        ->set('facturerMaintenant', false); // décoché : la facturation se fera plus tard
    $creation->call('save')->assertHasNoErrors();
    $client = Client::query()->where('raison_sociale', 'Lac Ventures')->firstOrFail();
    $contrat = Contrat::query()->where('client_id', $client->id)->firstOrFail();
    expect(Occupation::query()->where('contrat_id', $contrat->id)->exists())->toBeTrue()
        ->and(Facture::query()->count())->toBe(0);

    $liste = fn () => Livewire::withQueryParams(['vue' => 'reservations'])->test(BureauIndex::class);
    $liste()->assertSeeInOrder(['Bureau 12', 'Lac Ventures', 'À facturer']);

    $memoire = app(FacturerAbonnements::class)->facturer($contrat, CarbonImmutable::today());
    $liste()->assertSeeInOrder(['Lac Ventures', 'À facturer', 'MR-2027-0001']);

    $facture = ($this->solder)($memoire);
    $liste()->assertSee($facture->numero)->assertDontSee('MR-2027-0001')->assertDontSee('À facturer');

    // Renouvellement d'un contrat avec bureau : case cochée d'office.
    Livewire::test(ClientShow::class, ['client' => $client])->call('confirmRenew', $contrat->id)->assertSet('renewFacturer', true);
});
