<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\SupprimerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Livewire\Portal\PortalAvis;
use App\Livewire\Portal\PortalFactures;
use App\Livewire\Tresorerie\PaiementsIndex;
use App\Mail\AvisEcheanceMail;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\PaiementEnLigne;
use App\Models\Reglement;
use App\Services\AvisEcheances;
use App\Services\Comptabilite\Ecritures;
use App\Services\PaiementsEnLigne;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-20 09:00'));
    config(['citywork.paiement.actif' => true, 'citywork.paiement.prestataire' => 'simulation']);
    $this->actingAs(userWithRole(Role::Admin));
    $this->facture = factureAbonnement(90_000);
    $this->service = app(PaiementsEnLigne::class);
});

it('paie une facture par lien signé (simulation) et enregistre le règlement une seule fois', function () {
    $net = $this->facture->reste();
    $lien = $this->service->lien($this->facture);
    auth()->logout();

    $this->get($lien)->assertOk()->assertSee($this->facture->numero)->assertSee('Payer');
    $this->get(str_replace('signature=', 'signature=x', $lien))->assertForbidden();

    $r = $this->post($lien);
    $paiement = PaiementEnLigne::query()->sole();
    $r->assertRedirect(route('paiement.simulation', $paiement));
    expect($paiement->montant->equals($net))->toBeTrue()->and($paiement->statut)->toBe('en_attente');

    $this->get(route('paiement.simulation', $paiement))->assertOk()->assertSee('simulation');
    $this->post(route('paiement.simuler', $paiement), ['issue' => 'paye'])->assertRedirect(route('paiement.retour', $paiement));
    $this->get(route('paiement.retour', $paiement))->assertOk()->assertSee('Paiement reçu, merci');

    $paiement->refresh();
    $reglement = Reglement::query()->sole();
    expect($paiement->statut)->toBe('paye')->and($paiement->reglement_id)->toBe($reglement->id)
        ->and($reglement->mode)->toBe(ModeReglement::EnLigne)->and($reglement->source)->toBe('en_ligne')
        ->and($reglement->montant->equals($net))->toBeTrue()
        ->and($this->facture->fresh()->statut)->toBe(StatutFacture::Payee);

    // Retour rejoué, webhook, vérification : pas de second règlement.
    $this->get(route('paiement.retour', $paiement))->assertOk();
    $this->service->confirmer($paiement->fresh());
    expect(Reglement::query()->count())->toBe(1);

    // Facture réglée : plus rien à payer, et le règlement en ligne ne se supprime pas.
    $this->get($lien)->assertOk()->assertSee('Rien à payer');
    expect(fn () => app(SupprimerReglement::class)->handle($reglement))->toThrow(DomainException::class);
});

it('un paiement refusé ne crée aucun règlement ; prestataire indisponible : erreur propre', function () {
    [$paiement] = $this->service->initier($this->facture);
    $this->post(route('paiement.simuler', $paiement), ['issue' => 'echoue']);
    $this->get(route('paiement.retour', $paiement))->assertOk()->assertSee('Paiement non abouti');
    expect($paiement->fresh()->statut)->toBe('echoue')->and(Reglement::query()->count())->toBe(0);

    config(['citywork.paiement.prestataire' => 'konnect', 'citywork.paiement.konnect.api_key' => 'k', 'citywork.paiement.konnect.wallet_id' => 'w']);
    Http::fake(['*' => Http::response(['errors' => ['x']], 500)]);
    expect(fn () => $this->service->initier($this->facture))->toThrow(DomainException::class, 'momentanément indisponible');
    expect(PaiementEnLigne::query()->latest('id')->first()->statut)->toBe('echoue');

    config(['citywork.paiement.actif' => false]);
    expect($this->service->payable($this->facture))->toBeFalse();
});

it('Konnect : init-payment, webhook vérifié auprès de Konnect, trop-perçu signalé', function () {
    config(['citywork.paiement.prestataire' => 'konnect', 'citywork.paiement.konnect.api_key' => 'cle', 'citywork.paiement.konnect.wallet_id' => 'wallet1',
        'citywork.paiement.frais' => ['pourcent' => 150, 'fixe' => 0]]);
    $reste = $this->facture->reste()->millimes;
    $f2 = factureAbonnement(50_000);
    $reste2 = $f2->reste()->millimes;
    Http::fake([
        '*/payments/init-payment' => Http::sequence()
            ->push(['payUrl' => 'https://gateway.konnect.network/pay?ref=R1', 'paymentRef' => 'R1'])
            ->push(['payUrl' => 'https://k/pay', 'paymentRef' => 'R2']),
        '*/payments/R2' => Http::response(['payment' => ['status' => 'completed', 'amount' => $reste2]]),
        '*/payments/R1' => Http::sequence()
            ->push(['payment' => ['status' => 'pending']])
            ->push(['payment' => ['status' => 'completed', 'amount' => $reste, 'reachedAmount' => $reste, 'transactions' => [['status' => 'success', 'method' => 'bank_card']]]]),
    ]);

    [$paiement, $url] = $this->service->initier($this->facture);
    expect($url)->toBe('https://gateway.konnect.network/pay?ref=R1')->and($paiement->fresh()->reference_prestataire)->toBe('R1');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/init-payment') && $r->header('x-api-key')[0] === 'cle'
        && $r['receiverWalletId'] === 'wallet1' && $r['amount'] === $reste && $r['token'] === 'TND' && $r['orderId'] === $paiement->uuid
        && str_contains($r['webhook'], '/paiement/webhook/konnect'));

    // Webhook (GET ?payment_ref=) : encore en attente, puis payé.
    $this->get(route('paiement.webhook', 'konnect').'?payment_ref=R1')->assertOk();
    expect($paiement->fresh()->statut)->toBe('en_attente');
    $this->postJson(route('paiement.webhook', 'konnect'), ['payment_ref' => 'R1'])->assertOk();
    $paiement->refresh();
    expect($paiement->statut)->toBe('paye')->and($paiement->moyen)->toBe('bank_card')
        ->and($paiement->frais->millimes)->toBe(intdiv($reste * 150 + 5000, 10000));

    // Référence inconnue : ignorée.
    $this->get(route('paiement.webhook', 'konnect').'?payment_ref=INCONNU')->assertOk();

    // Deuxième paiement alors que la facture est déjà réglée entre-temps : à vérifier, pas de règlement.
    [$p2] = $this->service->initier($f2);
    app(EnregistrerReglement::class)->handle($f2, ['date' => today(), 'mode' => ModeReglement::Especes, 'montant' => $f2->reste()]);
    $p2 = $this->service->confirmer($p2);
    expect($p2->statut)->toBe('a_verifier')->and($p2->message)->toContain('Trop-perçu')->and($p2->reglement_id)->toBeNull();
});

it('Flouci et ClicToPay : création et vérification selon leurs API', function () {
    $reste = $this->facture->reste()->millimes;
    config(['citywork.paiement.prestataire' => 'flouci', 'citywork.paiement.flouci.public' => 'pub', 'citywork.paiement.flouci.private' => 'priv']);
    Http::fake([
        '*/generate_payment' => Http::response(['result' => ['success' => true, 'payment_id' => 'F1', 'link' => 'https://checkout.flouci.com/x/F1']]),
        '*/verify_payment/F1' => Http::response(['success' => true, 'result' => ['status' => 'SUCCESS', 'amount' => $reste, 'type' => 'card']]),
    ]);
    [$p, $url] = $this->service->initier($this->facture);
    expect($url)->toBe('https://checkout.flouci.com/x/F1');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/generate_payment') && $r->header('Authorization')[0] === 'Bearer pub:priv'
        && $r['amount'] === (string) $reste && $r['developer_tracking_id'] === $p->uuid);
    expect($this->service->confirmer($p)->statut)->toBe('paye');

    $f2 = factureAbonnement(40_000);
    config(['citywork.paiement.prestataire' => 'clictopay', 'citywork.paiement.clictopay.utilisateur' => 'u', 'citywork.paiement.clictopay.mot_de_passe' => 'p']);
    Http::fake([
        '*/register.do' => Http::response(['orderId' => 'C1', 'formUrl' => 'https://test.clictopay.com/payment/merchants/x/payment_fr.html?mdOrder=C1']),
        '*/getOrderStatusExtended.do' => Http::response(['orderStatus' => 6, 'actionCodeDescription' => 'Refusée']),
    ]);
    [$p2] = $this->service->initier($f2);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/register.do') && $r['currency'] === '788' && (int) $r['amount'] === $f2->reste()->millimes);
    expect($this->service->confirmer($p2))->statut->toBe('echoue')->message->toContain('Refusée');
});

it('portail : paie un avis d’échéance (la pièce du mois est créée au paiement) ; isolation', function () {
    $formule = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
    $client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'email' => 'compta@atlas.tn']);
    $contrat = Contrat::factory()->create(['client_id' => $client->id, 'formule_id' => $formule->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    $avis = app(AvisEcheances::class)->emettre($contrat, CarbonImmutable::parse('2027-03-01'));
    $autre = $this->facture;

    $this->actingAs($u = userWithRole(Role::Client, ['client_id' => $client->id]));
    Livewire::test(PortalAvis::class)->assertSee('Payer en ligne');
    $this->post(route('portal.payer', ['type' => 'avis', 'id' => $avis->id]))->assertRedirect();
    $this->post(route('portal.payer', ['type' => 'facture', 'id' => $autre->id]))->assertNotFound();

    $paiement = PaiementEnLigne::query()->sole();
    expect($paiement->facture_id)->toBeNull()->and($paiement->avis_echeance_id)->toBe($avis->id)->and($paiement->montant->equals($avis->net))->toBeTrue();
    expect(Facture::query()->where('client_id', $client->id)->count())->toBe(0);

    $this->post(route('paiement.simuler', $paiement), ['issue' => 'paye']);
    $this->get(route('paiement.retour', $paiement))->assertOk()->assertSee('Paiement reçu')->assertSee('Retour à mes factures');

    $piece = Facture::query()->where('client_id', $client->id)->sole();
    expect($piece->statut)->toBe(StatutFacture::Payee)->and($piece->mois_actif ?? $piece->mois)->toBe('2027-03')
        ->and($paiement->fresh()->facture_id)->toBe($piece->id);
    Livewire::test(PortalAvis::class)->assertDontSee('Payer en ligne');
    Livewire::test(PortalFactures::class)->assertSee($piece->numero)->assertDontSee('Payer en ligne');
});

it('lien dans l’e-mail d’avis, liste du personnel, écritures comptables et abandon après 2 jours', function () {
    config(['citywork.paiement.frais' => ['pourcent' => 0, 'fixe' => 500]]);
    $formule = Formule::factory()->create(['prix' => 90_000]);
    $contrat = Contrat::factory()->create(['formule_id' => $formule->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    $avis = app(AvisEcheances::class)->emettre($contrat, CarbonImmutable::parse('2027-03-01'));
    expect((new AvisEcheanceMail($avis))->render())->toContain('Payer en ligne')->toContain('/paiement/avis/'.$avis->id);
    config(['citywork.paiement.lien_emails' => false]);
    expect((new AvisEcheanceMail($avis))->render())->not->toContain('/paiement/avis/');

    [$p] = $this->service->initier($this->facture);
    $this->post(route('paiement.simuler', $p), ['issue' => 'paye']);
    $this->service->confirmer($p->fresh());
    [$enAttente] = $this->service->initier(factureAbonnement(30_000));

    Livewire::test(PaiementsIndex::class)->assertOk()->assertSee($this->facture->numero)->assertSee('Payé')->assertSee('En attente');

    $ecritures = app(Ecritures::class)->periode(CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2027-02-28'));
    $net = $this->facture->fresh()->net->millimes;
    expect($ecritures->where('compte', '5118')->sum('debit'))->toBe($net)
        ->and($ecritures->where('compte', '5118')->sum('credit'))->toBe(500)
        ->and($ecritures->where('compte', '627')->sum('debit'))->toBe(500);

    $this->travel(3)->days();
    expect($this->service->verifierEnAttente())->toMatchArray(['abandonnes' => 1]);
    expect($enAttente->fresh()->statut)->toBe('echoue');
    $this->artisan('citywork:paiements')->assertSuccessful();
});
