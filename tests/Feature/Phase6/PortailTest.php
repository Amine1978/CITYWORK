<?php

use App\Actions\Facturation\CreerDevis;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\TypeCourrier;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Portal\PortalDevis;
use App\Livewire\Portal\PortalFactures;
use App\Livewire\Portal\PortalHome;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Courrier;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Reglement;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $domiciliation = Formule::factory()->create(['nom' => 'Domiciliation annuelle', 'prix' => 90_000, 'reserve_bureau' => false]);

    $this->moi = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'email' => 'contact@atlas.tn']);
    $this->autre = Client::factory()->create(['raison_sociale' => 'Concurrent Secret', 'email' => 'info@secret.tn']);

    $this->monContrat = Contrat::factory()->create(['client_id' => $this->moi->id, 'formule_id' => $domiciliation->id]);
    dossierComplet($this->moi->id);
    $this->autreContrat = Contrat::factory()->create(['client_id' => $this->autre->id, 'formule_id' => $domiciliation->id]);
    $this->maFacture = app(FacturerAbonnements::class)->facturer($this->monContrat, today());
    $this->autreFacture = factureAbonnement(120_000, ['client_id' => $this->autre->id]);
    app(EnregistrerReglement::class)->handle($this->maFacture, ['date' => today(), 'mode' => ModeReglement::Cheque, 'montant' => Money::parse('40'), 'numero' => '1234567', 'banque' => 'BIAT']);
    app(EnregistrerReglement::class)->handle($this->autreFacture, ['date' => today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('10')]);
    $devis = fn (Client $c) => app(CreerDevis::class)->handle($c, $domiciliation, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2028-03-31'), 12, Money::parse('60'));
    $this->monDevis = $devis($this->moi);
    $this->autreDevis = $devis($this->autre);
    Courrier::query()->create(['client_id' => $this->moi->id, 'type' => TypeCourrier::Recommande, 'recu_le' => today(), 'expediteur' => 'Recette des finances', 'statut' => 'recu']);
    Courrier::query()->create(['client_id' => $this->autre->id, 'type' => TypeCourrier::Colis, 'recu_le' => today(), 'expediteur' => 'Expéditeur caché', 'statut' => 'recu']);

    $this->compte = userWithRole(Role::Client, ['client_id' => $this->moi->id]);
});

it('limite toutes les requêtes du portail aux données du client connecté', function () {
    $this->actingAs($this->compte);

    expect(Client::query()->pluck('id')->all())->toBe([$this->moi->id])
        ->and(Facture::query()->pluck('client_id')->unique()->all())->toBe([$this->moi->id])
        ->and(Contrat::query()->pluck('id')->all())->toBe([$this->monContrat->id])
        ->and(Devis::query()->pluck('id')->all())->toBe([$this->monDevis->id])
        ->and(Courrier::query()->count())->toBe(1)
        ->and(Reglement::query()->count())->toBe(1)
        ->and(Facture::find($this->autreFacture->id))->toBeNull();
});

it('ne restreint pas le personnel', function () {
    $this->actingAs(userWithRole(Role::Comptable));

    expect(Client::query()->count())->toBe(2)->and(Facture::query()->count())->toBe(2);
});

it('affiche l’espace du client sans rien des autres clients', function () {
    $this->actingAs($this->compte);

    Livewire::test(PortalHome::class)
        ->assertSee('Atlas Conseil')
        ->assertSee($this->maFacture->numero)
        ->assertSee('68,100') // 108,100 − 40
        ->assertSee('Recette des finances')
        ->assertSee('Attestation de domiciliation')
        ->assertDontSee('Concurrent Secret')
        ->assertDontSee($this->autreFacture->numero)
        ->assertDontSee('Expéditeur caché');

    Livewire::test(PortalFactures::class)
        ->assertSee($this->maFacture->numero)
        ->assertDontSee($this->autreFacture->numero)
        ->call('basculer', $this->maFacture->id)
        ->assertSee('Chèque');

    Livewire::test(PortalDevis::class)->assertSee($this->monDevis->numero)->assertDontSee($this->autreDevis->numero);

    $this->get(route('portal.home'))->assertOk();
    $this->get(route('portal.factures'))->assertOk();
    $this->get(route('portal.devis'))->assertOk();
});

it('télécharge ses pièces et pas celles des autres', function () {
    $this->actingAs($this->compte);

    $this->get(route('portal.factures.download', [$this->maFacture, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('portal.devis.download', [$this->monDevis, 'pdf']))->assertOk();
    $this->get(route('portal.contrats.download', [$this->monContrat, 'attestation', 'pdf']))->assertOk();
    $this->get(route('portal.contrats.download', [$this->monContrat, 'contrat', 'pdf']))->assertOk();

    $this->get(route('portal.factures.download', [$this->autreFacture, 'pdf']))->assertNotFound();
    $this->get(route('portal.devis.download', [$this->autreDevis, 'pdf']))->assertNotFound();
    $this->get(route('portal.contrats.download', [$this->autreContrat, 'attestation', 'pdf']))->assertNotFound();
});

it('refuse l’attestation pour un contrat hors domiciliation', function () {
    $bureau = Formule::factory()->avecBureau()->create(['nom' => 'Bureau privé']);
    $contrat = Contrat::factory()->create(['client_id' => $this->moi->id, 'formule_id' => $bureau->id]);
    $this->actingAs($this->compte);

    $this->get(route('portal.contrats.download', [$contrat, 'attestation', 'pdf']))->assertForbidden();
});

it('ferme l’application interne au client et le portail au personnel', function () {
    $this->actingAs($this->compte);
    $this->get(route('dashboard'))->assertRedirect(route('portal.home'));
    $this->get(route('factures.show', $this->maFacture))->assertRedirect(route('portal.home'));
    $this->get(route('factures.download', [$this->maFacture, 'pdf']))->assertRedirect(route('portal.home'));

    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('portal.home'))->assertRedirect(route('dashboard'));
});

it('invite le client au portail depuis sa fiche et suspend l’accès', function () {
    Notification::fake();
    $this->actingAs(userWithRole(Role::Admin));

    Livewire::test(ClientShow::class, ['client' => $this->autre])
        ->call('inviterPortail')
        ->assertDispatched('toast')
        ->assertSee('Invitation en attente');

    $compte = User::query()->where('email', 'info@secret.tn')->sole();
    expect($compte->client_id)->toBe($this->autre->id)->and($compte->isClient())->toBeTrue();
    Notification::assertSentTo($compte, InvitationNotification::class);

    Livewire::test(ClientShow::class, ['client' => $this->autre])->call('suspendrePortail');
    expect($compte->fresh()->is_active)->toBeFalse();

    // Adresse déjà prise par un autre utilisateur : refus.
    $this->moi->update(['email' => 'pris@citywork.tn']);
    userWithRole(Role::Accueil, ['email' => 'pris@citywork.tn']);
    $sansCompte = Client::factory()->create(['email' => 'pris@citywork.tn']);
    Livewire::test(ClientShow::class, ['client' => $sansCompte])->call('inviterPortail');
    expect($sansCompte->compte()->exists())->toBeFalse();
});

it('réserve l’invitation au portail à l’admin', function () {
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(ClientShow::class, ['client' => $this->autre])->call('inviterPortail')->assertForbidden();
});
