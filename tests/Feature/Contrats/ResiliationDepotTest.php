<?php

use App\Actions\Contrats\RenouvelerContrat;
use App\Actions\Contrats\ResilierContrat;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutContrat;
use App\Enums\StatutFacture;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Clients\DepotGarantie as DepotCard;
use App\Livewire\Portal\PortalHome;
use App\Models\Avoir;
use App\Models\Bureau;
use App\Models\Contrat;
use App\Models\DepotGarantie;
use App\Models\DepotMouvement;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Occupation;
use App\Services\Comptabilite\Ecritures;
use App\Services\DepotsGarantie;
use App\Services\Reservations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->formule = Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 900_000, 'caution_mois' => 2]);
    $this->bureau = Bureau::factory()->create(['intitule' => 'B-12']);
    $this->contrat = Contrat::factory()->create([
        'formule_id' => $this->formule->id, 'bureau_id' => $this->bureau->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    app(Reservations::class)->reserver($this->bureau, $this->contrat->client, $this->contrat->date_debut, $this->contrat->date_fin, $this->contrat);
    $this->billing = app(FacturerAbonnements::class);
});

function encaisserCaution(DepotGarantie $d, int $millimes): void
{
    app(DepotsGarantie::class)->encaisser($d, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Cheque, 'montant' => Money::ofMillimes($millimes), 'numero' => '0012']);
}

it('demande un dépôt de garantie selon la formule et le reporte au renouvellement', function () {
    $depot = $this->contrat->depot()->firstOrFail();
    expect($depot->montant->millimes)->toBe(1_800_000)->and($depot->statut)->toBe(DepotGarantie::ATTENDU);

    encaisserCaution($depot, 1_000_000);
    expect($depot->fresh()->statut)->toBe(DepotGarantie::ATTENDU);
    encaisserCaution($depot, 800_000);
    expect($depot->fresh()->statut)->toBe(DepotGarantie::ENCAISSE)
        ->and(fn () => encaisserCaution($depot, 1))->toThrow(DomainException::class);

    $nouveau = app(RenouvelerContrat::class)->handle($this->contrat)->contrat;
    expect($depot->fresh()->contrat_id)->toBe($nouveau->id)
        ->and(DepotGarantie::query()->count())->toBe(1);

    // Pas de caution pour une formule sans dépôt.
    $sans = Contrat::factory()->create(['formule_id' => Formule::factory()->create(['caution_mois' => 0])->id]);
    expect($sans->depot()->exists())->toBeFalse();
});

it('propose la sortie après le préavis et refuse une date hors contrat', function () {
    expect($this->contrat->sortieAuPlusTot(CarbonImmutable::parse('2027-03-10'))->toDateString())->toBe('2027-04-09');
    config(['citywork.preavis_mois' => 3]);
    expect($this->contrat->sortieAuPlusTot(CarbonImmutable::parse('2027-11-01'))->toDateString())->toBe('2027-12-31');

    expect(fn () => app(ResilierContrat::class)->handle($this->contrat, CarbonImmutable::parse('2028-02-01'), 'x'))->toThrow(DomainException::class);
});

it('résilie : fin du contrat, bureau libéré, prorata du dernier mois, pièces non réglées refacturées', function () {
    // Mars–mai facturés d'avance (non réglés).
    $piece = $this->billing->facturerPeriode($this->contrat, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-05-01'));

    $r = app(ResilierContrat::class)->handle($this->contrat, CarbonImmutable::parse('2027-04-15'), 'Départ');

    $c = $this->contrat->fresh();
    expect($c->statut)->toBe(StatutContrat::Resilie)
        ->and($c->date_fin->toDateString())->toBe('2027-04-15')
        ->and($c->date_fin_initiale->toDateString())->toBe('2027-12-31')
        ->and($c->estRenouvelable())->toBeFalse()
        ->and(Occupation::query()->where('contrat_id', $c->id)->firstOrFail()->au->toDateString())->toBe('2027-04-15')
        ->and($piece->fresh()->statut)->toBe(StatutFacture::Annulee)
        ->and($r['annulees'])->toBe([$piece->numero])
        ->and($r['avoirs'])->toBe([]);

    $refacture = $r['refacturees'][0];
    // Mars complet + avril 15/30 jours ; mai n'est plus facturé.
    expect($refacture->lignes->map(fn ($l) => $l->prix_unitaire->millimes)->all())->toBe([900_000, 450_000])
        ->and($refacture->lignes[1]->designation)->toContain('du 01/04/2027 au 15/04/2027 (prorata 15/30 jours)')
        // Seuls restent à facturer les mois antérieurs jamais facturés.
        ->and($this->billing->moisFacturables($c))->toBe(['2027-01', '2027-02']);

    // Le bureau est libre dès le lendemain de la sortie.
    expect(app(Reservations::class)->conflit($this->bureau->id, CarbonImmutable::parse('2027-04-16'), CarbonImmutable::parse('2027-04-30')))->toBeNull();
});

it('crédite par un avoir partiel la période réglée au-delà de la sortie, avec trop-perçu', function () {
    $f = $this->billing->facturerPeriode($this->contrat, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-05-01'));
    // 3 × 900 = 2 700 HT ; TVA 19 % = 513 ; timbre 1 → 3 214,000.
    app(EnregistrerReglement::class)->handle($f, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement, 'montant' => $f->net]);

    $effets = app(ResilierContrat::class)->effets($this->contrat, CarbonImmutable::parse('2027-04-15'));
    expect($effets)->toHaveCount(1)->and($effets[0]['action'])->toBe('crediter')->and($effets[0]['credit_ht']->millimes)->toBe(1_350_000);

    $r = app(ResilierContrat::class)->handle($this->contrat, CarbonImmutable::parse('2027-04-15'), 'Départ');
    /** @var Avoir $avoir */
    $avoir = $r['avoirs'][0];
    // Crédit : avril 450 + mai 900 = 1 350 HT ; TVA 256,500 ; sans timbre.
    expect($avoir->partiel)->toBeTrue()
        ->and($avoir->total_ht->millimes)->toBe(1_350_000)
        ->and($avoir->tva->millimes)->toBe(256_500)
        ->and($avoir->timbre->millimes)->toBe(0)
        ->and($avoir->net->millimes)->toBe(1_606_500)
        ->and($avoir->a_rembourser->millimes)->toBe(1_606_500)
        ->and($avoir->designation)->toContain($f->numero);

    $f->refresh();
    expect($f->statut)->toBe(StatutFacture::Payee)
        ->and($f->montant_credite->millimes)->toBe(1_606_500)
        ->and($f->reste()->millimes)->toBe(0)
        ->and($f->moisCouverts()->whereNotNull('mois_actif')->pluck('mois')->all())->toBe(['2027-03', '2027-04'])
        // Une facture avec avoir partiel ne s'annule plus.
        ->and(fn () => app(EmettreAvoir::class)->handle($f, 'x'))->toThrow(DomainException::class);
});

it('solde la caution : impayés, frais de remise en état, remboursement et trop-perçu', function () {
    $depot = $this->contrat->depot()->firstOrFail();
    encaisserCaution($depot, 1_800_000);
    $paye = $this->billing->facturerPeriode($this->contrat, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-04-01'));
    app(EnregistrerReglement::class)->handle($paye, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement, 'montant' => $paye->net]);

    app(ResilierContrat::class)->handle($this->contrat, CarbonImmutable::parse('2027-03-20'), 'Départ');
    $service = app(DepotsGarantie::class);
    expect($service->soldable($this->contrat->client))->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2027-03-21 10:00'));
    $impaye = $this->billing->facturer($this->contrat, CarbonImmutable::parse('2027-02-01'));
    expect($service->soldable($this->contrat->client))->toBeTrue();

    $r = $service->solder($this->contrat->client, [
        'date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement,
        'frais' => Money::ofMillimes(200_000), 'frais_designation' => 'Peinture',
    ]);

    // Frais 200 HT + TVA 38 + timbre 1 = 239 ; février impayé 900 + 171 + 1 = 1 072.
    $frais = $r['frais'];
    expect($frais)->not->toBeNull()
        ->and($frais->fresh()->statut)->toBe(StatutFacture::Payee)
        ->and($impaye->fresh()->statut)->toBe(StatutFacture::Payee)
        ->and($impaye->fresh()->reglements()->value('mode'))->toBe(ModeReglement::Caution)
        ->and($r['impute']->millimes)->toBe(1_311_000)
        ->and($r['rembourse']->millimes)->toBe(489_000)
        ->and($r['trop_percu']->isPositive())->toBeTrue()
        ->and($r['depot']->statut)->toBe(DepotGarantie::SOLDE)
        ->and($r['depot']->solde()->millimes)->toBe(0)
        ->and(Avoir::query()->whereNull('rembourse_le')->where('a_rembourser', '>', 0)->count())->toBe(0);

    // Écritures : 165 au crédit à l'encaissement, au débit au remboursement ; imputation en OD sur 165.
    $lignes = app(Ecritures::class)->periode(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'));
    $cautions = $lignes->where('compte', '165');
    expect($cautions->sum('credit'))->toBe(1_800_000)
        ->and($cautions->sum('debit'))->toBe(1_800_000);

    expect(fn () => $service->solder($this->contrat->client, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Virement]))->toThrow(DomainException::class);
    $this->get(route('depots.recu', $r['depot']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('portail : le client demande la résiliation, le centre la valide ou la refuse', function () {
    $client = $this->contrat->client;
    $portail = userWithRole(Role::Client, ['client_id' => $client->id]);
    $this->actingAs($portail);

    Livewire::test(PortalHome::class)
        ->call('ouvrirResiliation')->assertSet('resSouhaitee', '2027-04-09')
        ->set('resSouhaitee', '2027-03-20')->call('demanderResiliation')->assertHasErrors('resSouhaitee')
        ->set('resSouhaitee', '2027-04-30')->set('resMotif', 'Déménagement')->call('demanderResiliation')->assertHasNoErrors()
        ->assertSee('en attente de confirmation');

    $c = $this->contrat->fresh();
    expect($c->resiliationDemandee())->toBeTrue()->and($c->resiliation_souhaitee->toDateString())->toBe('2027-04-30');

    // Un autre client ne peut pas demander la résiliation de ce contrat.
    expect(userWithRole(Role::Client, ['client_id' => Contrat::factory()->create()->client_id])->can('demanderResiliation', $c))->toBeFalse();

    $this->actingAs(userWithRole(Role::Admin));
    Livewire::test(ClientShow::class, ['client' => $client])
        ->assertSee('Résiliation demandée')
        ->call('confirmRefus', $c->id)->set('resRefus', 'Engagement ferme jusqu’en juin')->call('refuserResiliation')->assertHasNoErrors();
    expect($c->fresh()->resiliation_statut)->toBe(Contrat::RESILIATION_REFUSEE);

    $this->actingAs($portail);
    Livewire::test(PortalHome::class)->assertSee('Engagement ferme')
        ->call('ouvrirResiliation')->set('resSouhaitee', '2027-05-31')->call('demanderResiliation')->assertHasNoErrors();

    $this->actingAs(userWithRole(Role::Admin));
    Livewire::test(ClientShow::class, ['client' => $client])
        ->call('confirmResilier', $c->id)->assertSet('resSortie', '2027-05-31')
        ->call('resilier')->assertHasNoErrors();
    expect($c->fresh()->statut)->toBe(StatutContrat::Resilie)->and($c->fresh()->resiliation_par_client)->toBeTrue();
});

it('carte dépôt : encaisser, modifier le montant ; accueil sans droit', function () {
    $client = $this->contrat->client;
    Livewire::test(DepotCard::class, ['client' => $client])
        ->assertSee('800,000')
        ->call('openEncaisser')->assertSet('montant', '1800,000')
        ->set('mode', 'cheque')->set('numero', '')->call('encaisser')->assertHasErrors('numero')
        ->set('numero', '445')->set('montant', '500')->call('encaisser')->assertHasNoErrors()
        ->call('editMontant')->set('montant', '400')->call('saveMontant')->assertHasErrors('montant')
        ->set('montant', '1500')->call('saveMontant')->assertHasNoErrors();
    expect($this->contrat->depot()->first()->montant->millimes)->toBe(1_500_000)
        ->and(DepotMouvement::query()->where('type', 'encaissement')->sum('montant'))->toEqual(500_000);

    $this->actingAs(userWithRole(Role::Accueil));
    Livewire::test(DepotCard::class, ['client' => $client])->call('openEncaisser')->assertForbidden();
    $this->get(route('depots.index'))->assertForbidden();

    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('depots.index'))->assertOk()->assertSee($client->raison_sociale);
});
