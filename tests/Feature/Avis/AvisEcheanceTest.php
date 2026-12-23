<?php

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\EnvoiAvis;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutAvis;
use App\Livewire\Factures\AvisEcheanceIndex;
use App\Livewire\Portal\PortalAvis;
use App\Mail\AvisEcheanceMail;
use App\Models\AvisEcheance;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Formule;
use App\Models\ReleveLigne;
use App\Services\AvisEcheances;
use App\Services\Rapprochement\Rapprochement;
use App\Support\Documents;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-20 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    Centre::current()->update(['infos' => [['cle' => 'RIB', 'valeur' => 'TN59 1000 6035 1835 9847 8831']]]);
    $formule = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
    $this->atlas = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'contact' => 'Sami Ben Ali', 'email' => 'compta@atlas.tn']);
    $this->nova = Client::factory()->create(['raison_sociale' => 'Nova Digital', 'email' => null]);
    $this->contratAtlas = Contrat::factory()->create(['client_id' => $this->atlas->id, 'formule_id' => $formule->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    Contrat::factory()->create(['client_id' => $this->nova->id, 'formule_id' => $formule->id, 'date_debut' => '2027-03-10', 'date_fin' => '2028-03-09']);
    // Contrat terminé avant mars : pas d'avis.
    Contrat::factory()->create(['formule_id' => $formule->id, 'date_debut' => '2026-03-01', 'date_fin' => '2027-02-28']);
    $this->mars = CarbonImmutable::parse('2027-03-01');
});

it('émet un avis numéroté par client pour le mois, au montant de la future facture', function () {
    $r = app(AvisEcheances::class)->emettreMois($this->mars, false);

    expect($r['creees'])->toHaveCount(2)->and($r['ignorees'])->toBe(0);
    $avis = AvisEcheance::query()->where('client_id', $this->atlas->id)->firstOrFail();
    expect($avis->numero)->toBe('AE-2027-0001')
        ->and($avis->mois)->toBe('2027-03')
        ->and($avis->echeance->toDateString())->toBe('2027-03-01')
        ->and($avis->total_ht->millimes)->toBe(90_000)
        ->and($avis->tva->millimes)->toBe(17_100)
        ->and($avis->net->millimes)->toBe(108_100)
        ->and($avis->designation)->toContain('Domiciliation – 2027-03');
    // Contrat qui débute en cours de mois : période ramenée au contrat.
    expect(AvisEcheance::query()->where('client_id', $this->nova->id)->firstOrFail()->periode_du->toDateString())->toBe('2027-03-10');

    // Deuxième passage : rien de nouveau ; l'unicité tient par client et par mois.
    expect(app(AvisEcheances::class)->emettreMois($this->mars, false)['creees'])->toBeEmpty()
        ->and(fn () => app(AvisEcheances::class)->emettre($this->contratAtlas, $this->mars))->toThrow(DomainException::class, 'a déjà un avis');
});

it('n’avise pas un mois déjà facturé et retrouve la pièce émise après l’avis', function () {
    $facture = app(FacturerAbonnements::class)->facturer($this->contratAtlas, $this->mars);
    expect(app(AvisEcheances::class)->aEmettre($this->mars)->pluck('client_id')->all())->toBe([$this->nova->id]);

    $avril = CarbonImmutable::parse('2027-04-01');
    $avis = app(AvisEcheances::class)->emettre($this->contratAtlas, $avril);
    expect(app(AvisEcheances::class)->pieces([$avis]))->toBe([]);
    $f = app(FacturerAbonnements::class)->facturer($this->contratAtlas, $avril);
    expect(app(AvisEcheances::class)->pieces([$avis])[$avis->id]->id)->toBe($f->id)
        ->and($facture->id)->not->toBe($f->id);
});

it('fixe l’échéance au 1er du mois, ou au délai habituel si le mois a commencé', function () {
    expect(AvisEcheances::echeance(CarbonImmutable::parse('2027-02-20'), $this->mars)->toDateString())->toBe('2027-03-01')
        ->and(AvisEcheances::echeance(CarbonImmutable::parse('2027-03-05'), $this->mars)->toDateString())->toBe('2027-03-20');
});

it('envoie l’avis par e-mail avec le PDF, ou le signale sans adresse', function () {
    Mail::fake();
    $r = app(AvisEcheances::class)->emettreMois($this->mars, true);
    $atlas = $r['creees']->firstWhere('client_id', $this->atlas->id)->fresh();
    $nova = $r['creees']->firstWhere('client_id', $this->nova->id)->fresh();

    Mail::assertSent(AvisEcheanceMail::class, function (AvisEcheanceMail $m) {
        $m->assertHasSubject('Avis d’échéance AE-2027-0001 – Mars 2027 – '.Centre::current()->nom);
        $m->assertSeeInText('Bonjour Sami Ben Ali');
        $m->assertSeeInText('TN59 1000 6035 1835 9847 8831');
        expect(array_map(fn ($a) => $a->as, $m->attachments()))->toBe(['AE-2027-0001.pdf']);

        return $m->hasTo('compta@atlas.tn');
    });
    expect($atlas->envoi)->toBe(EnvoiAvis::Envoye)->and($atlas->envoye_le)->not->toBeNull()
        ->and($nova->envoi)->toBe(EnvoiAvis::SansEmail);
    Mail::assertSentCount(1);
});

it('part automatiquement N jours avant le mois, selon la fiche du centre', function () {
    Mail::fake();
    $service = app(AvisEcheances::class);
    Centre::current()->update(['avis_jours_avant' => 5]);
    expect($service->automatique(CarbonImmutable::parse('2027-02-20'))['mois'])->toBeNull();

    $r = $service->automatique(CarbonImmutable::parse('2027-02-24'));
    expect($r)->toBe(['mois' => '2027-03', 'emis' => 2, 'envoyes' => 2]);
    Mail::assertSentCount(1); // Nova n'a pas d'e-mail

    // Le lendemain : rien de neuf.
    expect($service->automatique(CarbonImmutable::parse('2027-02-25')))->toBe(['mois' => '2027-03', 'emis' => 0, 'envoyes' => 0]);

    Centre::current()->update(['avis_automatique' => false]);
    $this->travelTo(CarbonImmutable::parse('2027-03-27'));
    $this->artisan('citywork:avis-echeance')->expectsOutputToContain('rien à faire')->assertSuccessful();
    expect(AvisEcheance::query()->where('mois', '2027-04')->count())->toBe(0);
});

it('annule un avis, qui peut alors être réémis', function () {
    $avis = app(AvisEcheances::class)->emettre($this->contratAtlas, $this->mars);
    app(AvisEcheances::class)->annuler($avis, 'Erreur de formule');

    expect($avis->fresh()->statut)->toBe(StatutAvis::Annule)->and($avis->fresh()->cle_active)->toBeNull()
        ->and(fn () => app(AvisEcheances::class)->envoyer($avis->fresh()))->toThrow(DomainException::class);
    expect(app(AvisEcheances::class)->emettre($this->contratAtlas, $this->mars)->numero)->toBe('AE-2027-0002');
});

it('rapproche un virement libellé avec le numéro de l’avis sur la pièce du mois', function () {
    $avis = app(AvisEcheances::class)->emettre($this->contratAtlas, $this->mars);
    $facture = app(FacturerAbonnements::class)->facturer($this->contratAtlas, $this->mars);
    $autre = factureAbonnement(90_000);

    $ligne = new ReleveLigne(['libelle' => 'VIR RECU '.$avis->numero, 'compte' => null, 'montant' => Money::parse('50'), 'mode' => ModeReglement::Virement, 'date_operation' => today()]);
    $s = app(Rapprochement::class)->suggerer($ligne);
    expect($s?->facture->id)->toBe($facture->id)->and($s?->score)->toBe(5)->and($autre->id)->not->toBe($facture->id);
});

it('écran : émet les avis du mois, envoie, annule, et télécharge le PDF et le Word', function () {
    Mail::fake();
    Livewire::withQueryParams(['mois' => '2027-03'])->test(AvisEcheanceIndex::class)
        ->assertSee('À émettre')
        ->call('ouvrirEmission')->assertSet('moisEmission', '2027-03')
        ->set('envoyer', false)->call('emettre')->assertDispatched('toast')
        ->assertSee('AE-2027-0001')->assertSee('Atlas Conseil')->assertSee('À envoyer');

    $avis = AvisEcheance::query()->where('client_id', $this->atlas->id)->firstOrFail();
    Livewire::test(AvisEcheanceIndex::class)->call('envoyerAvis', $avis->id)->assertDispatched('toast');
    expect($avis->fresh()->envoi)->toBe(EnvoiAvis::Envoye);

    Livewire::test(AvisEcheanceIndex::class)->call('confirmerAnnulation', $avis->id)
        ->set('motif', 'Résiliation')->call('annuler')->assertHasNoErrors();
    expect($avis->fresh()->estAnnule())->toBeTrue();

    $this->get(route('avis.download', ['avis' => $avis, 'format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('avis.download', ['avis' => $avis, 'format' => 'docx']))->assertOk();
    $html = view('documents.piece', ['doc' => Documents::avisEcheance($avis->fresh())])->render();
    expect($html)->toContain('Avis d’échéance N° AE-2027-0001')->toContain('n’est pas une facture')->toContain('Avis annulé : Résiliation');
});

it('réserve la rubrique : lecture seule pour le comptable, interdite à l’accueil', function () {
    app(AvisEcheances::class)->emettreMois($this->mars, false);
    $this->actingAs(userWithRole(Role::Comptable));
    Livewire::test(AvisEcheanceIndex::class)->assertOk()->assertDontSee('Émettre les avis')->call('ouvrirEmission')->assertForbidden();

    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('avis.index'))->assertForbidden();
});

it('portail : le client ne voit que ses avis en cours', function () {
    app(AvisEcheances::class)->emettreMois($this->mars, false);
    $avisNova = AvisEcheance::query()->withoutGlobalScopes()->where('client_id', $this->nova->id)->firstOrFail();
    $annule = app(AvisEcheances::class)->annuler(app(AvisEcheances::class)->emettre($this->contratAtlas, CarbonImmutable::parse('2027-04-01')), 'Test');

    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->atlas->id]));
    Livewire::test(PortalAvis::class)->assertSee('AE-2027-0001')->assertDontSee($avisNova->numero)->assertDontSee($annule->numero);
    $this->get(route('portal.avis.download', ['avis' => AvisEcheance::query()->firstOrFail(), 'format' => 'pdf']))->assertOk();
    $this->get(route('portal.avis.download', ['avis' => $avisNova->id, 'format' => 'pdf']))->assertNotFound();
});
