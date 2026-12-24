<?php

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Role;
use App\Models\Contrat;
use App\Models\Formule;
use App\Services\AvisEcheances;
use App\Support\Documents;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-05 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->contrat = Contrat::factory()->create([
        'formule_id' => Formule::factory()->create(['nom' => 'Bureau privé duo', 'prix' => 900_000])->id,
        'date_debut' => '2027-01-15', 'date_fin' => '2028-01-14',
    ]);
});

it('indique la période de location du mois facturé, bornée par le contrat, et non la durée du contrat', function () {
    $f = app(FacturerAbonnements::class)->facturerPeriode($this->contrat, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-02-01'));

    expect($f->lignes->pluck('designation')->all())->toBe([
        'Bureau privé duo – 2027-01 – Période : du 15/01/2027 au 31/01/2027 (prorata 17/31 jours)',
        'Bureau privé duo – 2027-02 – Période : du 01/02/2027 au 28/02/2027',
    ])
        // 900,000 × 17/31 = 493,548387… → 493,548 ; février complet.
        ->and($f->lignes->map(fn ($l) => $l->prix_unitaire->millimes)->all())->toBe([493_548, 900_000])
        ->and($f->total_ht->millimes)->toBe(1_393_548)
        ->and($f->periode_du->toDateString())->toBe('2027-01-15')
        ->and($f->periode_au->toDateString())->toBe('2027-02-28')
        ->and(FacturerAbonnements::designation($this->contrat, '2028-01'))->toBe('Bureau privé duo – 2028-01 – Période : du 01/01/2028 au 14/01/2028 (prorata 14/31 jours)');
});

it('reprend la période de location du mois sur l’avis d’échéance', function () {
    $avis = app(AvisEcheances::class)->emettre($this->contrat, CarbonImmutable::parse('2027-03-01'));

    expect($avis->designation)->toBe('Bureau privé duo – 2027-03 – Période : du 01/03/2027 au 31/03/2027');
});

it('renouvellement en cours de mois : une pièce, une ligne par contrat au prorata', function () {
    $nouveau = Contrat::factory()->create([
        'client_id' => $this->contrat->client_id, 'formule_id' => $this->contrat->formule_id,
        'date_debut' => '2028-01-15', 'date_fin' => '2029-01-14', 'prix_mensuel' => 990_000,
    ]);
    $abonnements = app(FacturerAbonnements::class);

    expect($abonnements->aFacturer(CarbonImmutable::parse('2028-01-01'))->pluck('id')->all())->toBe([$nouveau->id]);
    $f = $abonnements->facturer($nouveau, CarbonImmutable::parse('2028-01-01'));

    expect($f->lignes->pluck('designation')->all())->toBe([
        'Bureau privé duo – 2028-01 – Période : du 01/01/2028 au 14/01/2028 (prorata 14/31 jours)',
        'Bureau privé duo – 2028-01 – Période : du 15/01/2028 au 31/01/2028 (prorata 17/31 jours)',
    ])
        // 900,000 × 14/31 = 406,452 ; 990,000 × 17/31 = 542,903.
        ->and($f->lignes->map(fn ($l) => $l->prix_unitaire->millimes)->all())->toBe([406_452, 542_903])
        ->and($f->periode_du->toDateString())->toBe('2028-01-01')
        ->and($f->periode_au->toDateString())->toBe('2028-01-31')
        // Le mois est couvert pour le client : pas de seconde pièce.
        ->and($abonnements->aFacturer(CarbonImmutable::parse('2028-01-01')))->toBeEmpty();
});

it('avis d’échéance d’un mois partagé : mêmes lignes et même montant que la pièce', function () {
    Contrat::factory()->create([
        'client_id' => $this->contrat->client_id, 'formule_id' => $this->contrat->formule_id,
        'date_debut' => '2028-01-15', 'date_fin' => '2029-01-14', 'prix_mensuel' => 990_000,
    ]);
    $avis = app(AvisEcheances::class)->emettre($this->contrat, CarbonImmutable::parse('2028-01-01'));

    expect($avis->lignes)->toHaveCount(2)
        ->and($avis->total_ht->millimes)->toBe(406_452 + 542_903)
        ->and(Documents::avisEcheance($avis)['lignes'])->toHaveCount(2);
});
