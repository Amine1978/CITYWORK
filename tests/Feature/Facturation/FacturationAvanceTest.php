<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Creneau;
use App\Enums\Role;
use App\Exceptions\MoisDejaFactures;
use App\Livewire\Clients\ClientIndex;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Contrats\ContratIndex;
use App\Livewire\Salles\SalleIndex;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\FactureMois;
use App\Models\Formule;
use App\Models\ReservationSalle;
use App\Models\Salle;
use App\Services\EtatFacturation;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->facturation = app(FacturerAbonnements::class);
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);
    $this->contrat = Contrat::factory()->create([
        'client_id' => $this->client->id,
        'formule_id' => Formule::factory()->avecBureau()->create(['nom' => 'Bureau privé', 'prix' => 950_000])->id,
        'date_debut' => '2027-03-01', 'date_fin' => '2028-02-29',
    ]);
    $this->m = fn (string $ym) => CarbonImmutable::parse($ym.'-01');
});

it('facture plusieurs mois futurs en une pièce, une ligne par mois', function () {
    $f = $this->facturation->facturerPeriode($this->contrat, ($this->m)('2027-04'), ($this->m)('2027-06'));

    expect($f->numero)->toBe('FA-2027-0001')
        ->and($f->date->toDateString())->toBe('2027-03-10') // émise le jour même, pour des mois futurs
        ->and($f->lignes->pluck('designation')->all())->toBe([
            'Bureau privé – 2027-04 – Période : du 01/03/2027 au 29/02/2028',
            'Bureau privé – 2027-05 – Période : du 01/03/2027 au 29/02/2028',
            'Bureau privé – 2027-06 – Période : du 01/03/2027 au 29/02/2028',
        ])
        ->and($f->total_ht->millimes)->toBe(2_850_000)
        ->and($f->tva->millimes)->toBe(541_500)
        ->and($f->net->millimes)->toBe(3_392_500)
        ->and($f->moisLabel())->toBe('2027-04 → 2027-06')
        ->and($f->moisCouverts->pluck('mois')->all())->toBe(['2027-04', '2027-05', '2027-06']);

    // La facturation mensuelle ignore les mois déjà couverts, pas les autres.
    expect($this->facturation->aFacturer(($this->m)('2027-05')))->toHaveCount(0)
        ->and($this->facturation->aFacturer(($this->m)('2027-03')))->toHaveCount(1)
        ->and($this->facturation->aFacturer(($this->m)('2027-07')))->toHaveCount(1)
        ->and($this->facturation->dejaFactures(($this->m)('2027-05')))->toBe(1)
        ->and($this->facturation->moisFacturables($this->contrat))->toHaveCount(9)
        ->and(app(EtatFacturation::class)->lignes(($this->m)('2027-03'), CarbonImmutable::parse('2027-03-31'))->first()['periode'] ?? null)->toBe('2027-04 → 2027-06');

    $mars = $this->facturation->handle(($this->m)('2027-03'));
    expect($mars['creees'])->toHaveCount(1)->and($mars['creees']->first()->lignes)->toHaveCount(1);
});

it('refuse un mois déjà facturé ou hors du contrat, et libère les mois à l’annulation', function () {
    $this->facturation->facturer($this->contrat, ($this->m)('2027-05'));

    expect(fn () => $this->facturation->facturerPeriode($this->contrat, ($this->m)('2027-04'), ($this->m)('2027-06')))
        ->toThrow(MoisDejaFactures::class, 'Ce mois est déjà facturé : mai 2027.')
        ->and(fn () => $this->facturation->facturerPeriode($this->contrat, ($this->m)('2028-01'), ($this->m)('2028-03')))
        ->toThrow(DomainException::class, 'Les mois doivent être compris dans le contrat (du 01/03/2027 au 29/02/2028).')
        ->and(fn () => $this->facturation->facturerPeriode($this->contrat, ($this->m)('2027-06'), ($this->m)('2027-04')))
        ->toThrow(DomainException::class, 'Le mois de fin doit suivre le mois de début.')
        ->and(Facture::query()->count())->toBe(1);

    $f = $this->facturation->facturerPeriode($this->contrat, ($this->m)('2027-06'), ($this->m)('2027-08'));
    app(EmettreAvoir::class)->handle($f, 'Départ anticipé');
    expect(FactureMois::query()->where('facture_id', $f->id)->whereNotNull('mois_actif')->count())->toBe(0)
        ->and($this->facturation->facturerPeriode($this->contrat, ($this->m)('2027-06'), ($this->m)('2027-07'))->numero)->toBe('FA-2027-0003');
});

it('suit le réglage mémoire de règlement', function () {
    Centre::current()->update(['facturation_memoire' => true]);
    $f = $this->facturation->facturerPeriode($this->contrat, ($this->m)('2027-04'), ($this->m)('2027-05'));

    expect($f->numero)->toBe('MR-2027-0001')->and($f->estMemoire())->toBeTrue()->and($f->moisCouverts)->toHaveCount(2);
});

it('écran : « Facturer à l’avance » depuis la fiche client et la liste des contrats', function () {
    Livewire::test(ContratIndex::class)->assertSeeHtml('wire:click="confirmAvance('.$this->contrat->id.')"');

    $page = Livewire::test(ClientShow::class, ['client' => $this->client])
        ->assertSee('Facturer à l’avance')
        ->call('confirmAvance', $this->contrat->id)
        ->assertSet('showAvanceModal', true)->assertSet('avanceDu', '2027-03')->assertSet('avanceAu', '2027-03')
        ->set('avanceDu', '2027-04')->set('avanceAu', '2027-06')
        ->assertSee('3 mois ×')->assertSee('392,500');
    $page->call('facturerAvance')->assertHasNoErrors()->assertRedirect(route('factures.show', Facture::query()->firstOrFail()));

    Livewire::test(ClientShow::class, ['client' => $this->client])
        ->call('confirmAvance', $this->contrat->id)
        ->set('avanceDu', '2027-03')->set('avanceAu', '2027-05')
        ->call('facturerAvance')->assertHasErrors('avanceAu')
        ->assertSee('Ces mois sont déjà facturés : avril 2027, mai 2027.');
});

it('facture à la création du client et au renouvellement', function () {
    $dom = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
    Livewire::test(ClientIndex::class)->call('create')
        ->set('form.raison_sociale', 'Nova Digital')->set('form.email', 'nova@example.tn')
        ->set('contrat.formule_id', (string) $dom->id)->set('contrat.date_debut', '2027-04-01')->set('contrat.date_fin', '2028-03-31')
        ->set('facturerMaintenant', true)->assertSee('Jusqu’au mois')->set('facturerJusqua', '2027-09')
        ->call('save')->assertHasNoErrors();
    $nova = Client::query()->where('raison_sociale', 'Nova Digital')->firstOrFail();
    $piece = Facture::query()->where('client_id', $nova->id)->firstOrFail();
    expect($piece->moisLabel())->toBe('2027-04 → 2027-09')->and($piece->lignes)->toHaveCount(6);

    $this->travelTo(CarbonImmutable::parse('2028-02-10'));
    Livewire::test(ClientShow::class, ['client' => $this->client])
        ->call('confirmRenew', $this->contrat->id)
        ->set('renewFacturer', true)->set('renewJusqua', '2028-05')
        ->call('renew')->assertDispatched('toast');
    $nouveau = Contrat::query()->where('client_id', $this->client->id)->latest('id')->firstOrFail();
    $f = Facture::query()->where('contrat_id', $nouveau->id)->firstOrFail();
    expect($nouveau->date_debut->toDateString())->toBe('2028-03-01')
        ->and($f->moisLabel())->toBe('2028-03 → 2028-05');
});

it('facture une réservation de salle future dès la réservation', function () {
    $salle = Salle::query()->create(['nom' => 'Salle Carthage', 'capacite' => 8, 'tarif_demi_journee' => '70', 'tarif_journee' => '120']);
    $nova = Client::factory()->create(['raison_sociale' => 'Nova Digital']);

    Livewire::test(SalleIndex::class)
        ->call('nouvelle', $salle->id, '2027-05-20', Creneau::Journee->value)
        ->set('client_id', (string) $nova->id)
        ->assertSee('Facturer maintenant')
        ->set('facturerMaintenant', true)
        ->call('reserver')->assertHasNoErrors()->assertDispatched('toast');

    $r = ReservationSalle::query()->where('client_id', $nova->id)->firstOrFail();
    expect($r->facture_id)->not->toBeNull()->and($r->facture->date->toDateString())->toBe('2027-03-10');
});
