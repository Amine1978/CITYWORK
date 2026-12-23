<?php

use App\Actions\Facturation\AnnulerMemoire;
use App\Actions\Facturation\EditerFacture;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Enums\NatureFacture;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Exceptions\FactureImmuable;
use App\Livewire\Centre\EditCentre;
use App\Livewire\Factures\FactureIndex;
use App\Livewire\Factures\FactureShow;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\ReleveLigne;
use App\Services\Comptabilite\Ecritures;
use App\Services\EtatFacturation;
use App\Services\Rapprochement\Rapprochement;
use App\Services\Relances;
use App\Support\Documents;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-05 10:00'));
    $this->actingAs($this->admin = userWithRole(Role::Admin));
    Centre::current()->update(['facturation_memoire' => true]);
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'compte_comptable' => '411201']);
    $this->contrat = Contrat::factory()->create([
        'client_id' => $this->client->id,
        'formule_id' => Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 100_000])->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ]);
    $this->memoire = app(FacturerAbonnements::class)->facturer($this->contrat, CarbonImmutable::parse('2027-03-01'));
    $this->regler = fn (Facture $f, string $montant, string $date = '2027-03-10') => app(EnregistrerReglement::class)
        ->handle($f, ['mode' => ModeReglement::Virement, 'date' => CarbonImmutable::parse($date), 'montant' => Money::parse($montant)]);
});

it('émet un mémoire de règlement numéroté, présenté comme la facture', function () {
    $m = $this->memoire;
    expect($m->numero)->toBe('MR-2027-0001')
        ->and($m->nature)->toBe(NatureFacture::Memoire)
        ->and($m->memoire_numero)->toBe('MR-2027-0001')
        ->and($m->memoire_date->toDateString())->toBe('2027-03-05')
        ->and($m->net->millimes)->toBe(120_000) // 100 HT + 19 TVA + 1 timbre
        // Aucun numéro FA consommé (le compteur annuel peut exister, à zéro).
        ->and((int) DB::table('document_sequences')->where('type', 'facture')->where('annee', 2027)->value('dernier_numero'))->toBe(0)
        // Toujours une seule pièce d'abonnement par client et par mois.
        ->and(app(FacturerAbonnements::class)->aFacturer(CarbonImmutable::parse('2027-03-01')))->toHaveCount(0);

    $doc = Documents::facture($m);
    expect($doc['title'])->toBe('Mémoire de règlement N° MR-2027-0001')
        ->and($doc['notes'])->toContain('Ce mémoire de règlement n’est pas une facture. La facture sera établie à réception du règlement.');

    // Le réglage du centre désactivé : facture directe.
    Centre::current()->update(['facturation_memoire' => false]);
    $direct = app(FacturerAbonnements::class)->facturer(Contrat::factory()->create(['date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']), CarbonImmutable::parse('2027-03-01'));
    expect($direct->numero)->toBe('FA-2027-0001')->and($direct->estMemoire())->toBeFalse()->and($direct->memoire_numero)->toBeNull();
});

it('édite la facture dès un règlement : numéro FA, date du jour, mémoire cité', function () {
    expect(fn () => app(EditerFacture::class)->handle($this->memoire))->toThrow(DomainException::class, 'premier règlement')
        ->and($this->admin->can('editer', $this->memoire))->toBeFalse();

    ($this->regler)($this->memoire, '50');
    $this->travelTo(CarbonImmutable::parse('2027-03-25 09:00')); // échéance du mémoire (20/03) dépassée
    $f = app(EditerFacture::class)->handle($this->memoire->fresh());

    expect($f->numero)->toBe('FA-2027-0001')
        ->and($f->nature)->toBe(NatureFacture::Facture)
        ->and($f->date->toDateString())->toBe('2027-03-25')
        ->and($f->echeance->toDateString())->toBe('2027-03-25')
        ->and($f->memoire_numero)->toBe('MR-2027-0001')
        ->and($f->vientDUnMemoire())->toBeTrue()
        ->and($f->statut)->toBe(StatutFacture::Partiel)
        ->and($f->reglements)->toHaveCount(1)
        ->and($f->net->millimes)->toBe(120_000)
        ->and(Facture::query()->count())->toBe(1);

    $doc = Documents::facture($f);
    expect($doc['title'])->toBe('Facture N° FA-2027-0001')
        ->and($doc['meta'])->toContain(['Mémoire de règlement', 'MR-2027-0001 du 05/03/2027'])
        ->and(fn () => app(EditerFacture::class)->handle($f))->toThrow(DomainException::class, 'déjà éditée');

    // Une facture éditée est immuable ; un mémoire aussi, hors édition.
    expect(fn () => $f->fresh()->update(['total_ht' => Money::parse('1')]))->toThrow(FactureImmuable::class);
    $autre = app(FacturerAbonnements::class)->facturer(Contrat::factory()->create(['date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']), CarbonImmutable::parse('2027-03-01'));
    expect(fn () => $autre->update(['numero' => 'FA-2027-0099']))->toThrow(FactureImmuable::class);
});

it('annule un mémoire sans avoir, seulement sans règlement, et libère le mois', function () {
    expect(fn () => app(EmettreAvoir::class)->handle($this->memoire, 'Erreur'))->toThrow(DomainException::class, 'sans avoir');

    app(AnnulerMemoire::class)->handle($this->memoire, 'Erreur de formule');
    $m = $this->memoire->fresh();
    expect($m->statut)->toBe(StatutFacture::Annulee)->and($m->motif_annulation)->toBe('Erreur de formule')->and($m->mois_actif)->toBeNull()
        ->and(Documents::facture($m)['stamp']['label'])->toBe('Annulé');

    $nouveau = app(FacturerAbonnements::class)->facturer($this->contrat, CarbonImmutable::parse('2027-03-01'));
    expect($nouveau->numero)->toBe('MR-2027-0002');
    ($this->regler)($nouveau, '10');
    expect(fn () => app(AnnulerMemoire::class)->handle($nouveau->fresh(), 'X'))->toThrow(DomainException::class, 'règlements');
});

it('garde les mémoires hors de l’état de facturation et du journal des ventes, mais pas des encaissements', function () {
    $autre = app(FacturerAbonnements::class)->facturer(Contrat::factory()->create(['date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']), CarbonImmutable::parse('2027-03-01'));
    ($this->regler)($autre, '10'); // le prix du contrat est aléatoire : rester sous le net
    $facture = app(EditerFacture::class)->handle($autre->fresh());
    ($this->regler)($this->memoire, '20');

    $du = CarbonImmutable::parse('2027-03-01');
    $au = CarbonImmutable::parse('2027-03-31');
    expect(app(EtatFacturation::class)->lignes($du, $au)->pluck('numero')->all())->toBe([$facture->numero]);

    $pieces = app(Ecritures::class)->periode($du, $au)->pluck('piece')->unique()->values()->all();
    expect($pieces)->toContain($facture->numero)->not->toContain('MR-2027-0001')
        ->and(count($pieces))->toBe(3); // la facture et deux encaissements
});

it('relance un mémoire avec son propre texte et le rapproche par son numéro', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-28'));
    $b = app(Relances::class)->brouillon($this->memoire);
    expect($b['objet'])->toBe('Rappel de paiement – mémoire de règlement MR-2027-0001')
        ->and($b['message'])->toContain('le mémoire de règlement MR-2027-0001 du 05/03/2027, arrivé à échéance le 20/03/2027, n’est pas encore réglé');

    // Virement libellé avec le numéro du mémoire, après l'édition de la facture.
    ($this->regler)($this->memoire, '20');
    $f = app(EditerFacture::class)->handle($this->memoire->fresh());
    $ligne = new ReleveLigne(['libelle' => 'VIR SOLDE MR-2027-0001', 'compte' => null, 'montant' => Money::parse('50'), 'mode' => ModeReglement::Virement, 'date_operation' => today()]);
    $s = app(Rapprochement::class)->suggerer($ligne);
    expect($s?->facture->id)->toBe($f->id)->and($s?->score)->toBe(5);
});

it('écran : édite la facture, annule un mémoire, filtre et règle le mode dans la fiche du centre', function () {
    ($this->regler)($this->memoire, '120');

    Livewire::test(FactureShow::class, ['facture' => $this->memoire->fresh()])
        ->assertSee('Mémoire de règlement N° MR-2027-0001')
        ->call('confirmEditer')->assertSet('showEditerModal', true)
        ->call('editer')->assertDispatched('toast')
        ->assertSee('Facture N° FA-2027-0001')->assertSee('Issue du mémoire MR-2027-0001 du 05/03/2027')
        ->assertDontSee('Éditer la facture');

    $autre = app(FacturerAbonnements::class)->facturer(Contrat::factory()->create(['date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']), CarbonImmutable::parse('2027-03-01'));
    Livewire::test(FactureShow::class, ['facture' => $autre])
        ->assertSee('La facture pourra être éditée dès le premier règlement.')
        ->assertSee('Annuler le mémoire')
        ->call('confirmCancel')->set('motif', 'Client parti')->call('cancel')->assertHasNoErrors();
    expect($autre->fresh()->statut)->toBe(StatutFacture::Annulee)->and($autre->fresh()->avoir)->toBeNull();

    Livewire::test(FactureIndex::class)->set('nature', 'memoire')->assertSee('MR-2027-0002')->assertDontSee('FA-2027-0001')
        ->set('nature', 'facture')->assertSee('FA-2027-0001')->assertDontSee('MR-2027-0002');

    Livewire::test(EditCentre::class)->assertSet('form.facturation_memoire', true)
        ->set('form.facturation_memoire', false)->call('save');
    expect(Centre::query()->first()->facturationParMemoire())->toBeFalse();
});

it('portail : le client voit ses mémoires et la facture qui en est issue', function () {
    ($this->regler)($this->memoire, '120');
    app(EditerFacture::class)->handle($this->memoire->fresh());
    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->client->id]));

    $this->get(route('portal.factures'))->assertOk()->assertSee('FA-2027-0001')->assertSee('Mémoire MR-2027-0001');
});
