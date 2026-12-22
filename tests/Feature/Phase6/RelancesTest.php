<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\NiveauRelance;
use App\Enums\Role;
use App\Enums\StatutRelance;
use App\Jobs\EnvoyerRelance;
use App\Livewire\Relances\RelanceIndex;
use App\Mail\RelanceMail;
use App\Models\Client;
use App\Models\Relance;
use App\Services\Relances;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00'));
    $this->admin = userWithRole(Role::Admin);
    $this->actingAs($this->admin);
    $client = Client::factory()->create(['raison_sociale' => 'Sahel Import', 'contact' => 'Amel Ben Ali', 'email' => 'compta@sahel-import.tn']);
    $this->facture = factureAbonnement(90_000, ['client_id' => $client->id]); // 108,100, échéance 16/03/2027
    app(EnregistrerReglement::class)->handle($this->facture, ['date' => today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('50')]);
    $this->facture->refresh();
    $this->travelTo(CarbonImmutable::parse('2027-03-25 09:00'));
    $this->relances = app(Relances::class);
});

it('liste les factures échues avec le nombre de relances', function () {
    $pasEchue = factureAbonnement(90_000);
    $liste = $this->relances->enRetard()->get();

    expect($liste->pluck('id')->all())->toBe([$this->facture->id])
        ->and($liste->first()->relances_envoyees)->toBe(0)
        ->and($pasEchue->echeance->isFuture())->toBeTrue();
});

it('enchaîne les trois niveaux et cite le reste à payer', function () {
    Mail::fake();

    $b1 = $this->relances->brouillon($this->facture);
    expect($b1['niveau'])->toBe(NiveauRelance::Rappel)
        ->and($b1['objet'])->toBe('Rappel de paiement – facture '.$this->facture->numero)
        ->and($b1['message'])->toContain('Amel Ben Ali')->toContain('58,100')->toContain('16/03/2027');

    $this->relances->envoyer($this->facture, $b1['objet'], $b1['message'], $this->admin);
    $b2 = $this->relances->brouillon($this->facture->fresh());
    expect($b2['niveau'])->toBe(NiveauRelance::DeuxiemeRappel)->and($b2['message'])->toContain('sous 8 jours')->toContain('02/04/2027');

    $this->relances->envoyer($this->facture, $b2['objet'], $b2['message'], $this->admin);
    $b3 = $this->relances->brouillon($this->facture->fresh());
    expect($b3['niveau'])->toBe(NiveauRelance::DernierAvis)->and($b3['message'])->toContain('suspendre')->toContain('domiciliation');

    $this->relances->envoyer($this->facture, $b3['objet'], $b3['message'], $this->admin);
    expect(NiveauRelance::apres(3))->toBe(NiveauRelance::DernierAvis)
        ->and(Relance::query()->pluck('niveau')->map->value->sort()->values()->all())->toBe([1, 2, 3]);
});

it('envoie la relance en file d’attente avec la facture en PDF et note l’envoi', function () {
    Mail::fake();

    $relance = $this->relances->envoyer($this->facture, 'Objet modifié', "Bonjour,\n\nTexte modifié.", $this->admin);

    Mail::assertSent(RelanceMail::class, function (RelanceMail $mail) {
        $mail->assertHasSubject('Objet modifié');
        $mail->assertSeeInHtml('Texte modifié.');

        return $mail->hasTo('compta@sahel-import.tn') && count($mail->attachments()) === 1;
    });
    $relance->refresh();
    expect($relance->statut)->toBe(StatutRelance::Envoyee)
        ->and($relance->envoyee_le)->not->toBeNull()
        ->and($relance->montant->millimes)->toBe(58_100)
        ->and($relance->envoye_par)->toBe($this->admin->id);
});

it('met l’envoi en file d’attente et marque l’échec', function () {
    Queue::fake();
    $relance = $this->relances->envoyer($this->facture, 'Objet', 'Message', $this->admin);

    Queue::assertPushed(EnvoyerRelance::class, fn ($job) => $job->relance->is($relance));
    expect($relance->statut)->toBe(StatutRelance::EnFile);

    (new EnvoyerRelance($relance))->failed(new RuntimeException('SMTP indisponible'));
    expect($relance->fresh()->statut)->toBe(StatutRelance::Echec)->and($relance->fresh()->erreur)->toBe('SMTP indisponible');
    // Une relance en échec ne compte pas dans le niveau.
    expect($this->relances->niveau($this->facture->fresh()))->toBe(NiveauRelance::Rappel);
});

it('refuse une facture réglée ou un client sans e-mail', function () {
    Mail::fake();
    $this->facture->client->update(['email' => null]);
    expect(fn () => $this->relances->envoyer($this->facture, 'O', 'M'))->toThrow(DomainException::class, 'e-mail');

    $this->facture->client->update(['email' => 'a@b.tn']);
    app(EnregistrerReglement::class)->handle($this->facture, ['date' => today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('58,100')]);
    expect(fn () => $this->relances->envoyer($this->facture->fresh(), 'O', 'M'))->toThrow(DomainException::class);
    expect(Relance::query()->count())->toBe(0);
});

it('relance automatiquement au plus une fois par intervalle et trois fois au total', function () {
    Mail::fake();
    config(['citywork.relances.intervalle_jours' => 7]);

    expect($this->relances->relancerAutomatiquement())->toBe(['envoyees' => 1, 'erreurs' => 0]);
    expect($this->relances->relancerAutomatiquement())->toBe(['envoyees' => 0, 'erreurs' => 0]);

    $this->travelTo(now()->addDays(7));
    $this->relances->relancerAutomatiquement();
    $this->travelTo(now()->addDays(7));
    $this->relances->relancerAutomatiquement();
    $this->travelTo(now()->addDays(7));
    expect($this->relances->relancerAutomatiquement()['envoyees'])->toBe(0)
        ->and(Relance::query()->where('automatique', true)->count())->toBe(3);

    $this->artisan('citywork:relances --dry-run')->assertSuccessful();
});

it('prépare, modifie et envoie une relance depuis la page', function () {
    Mail::fake();

    Livewire::test(RelanceIndex::class)
        ->assertSee($this->facture->numero)
        ->call('preparer', $this->facture->id)
        ->assertSet('showApercu', true)
        ->assertSet('objet', 'Rappel de paiement – facture '.$this->facture->numero)
        ->set('message', '')
        ->call('envoyer')
        ->assertHasErrors('message')
        ->set('message', 'Merci de régler 58,100 TND.')
        ->call('envoyer')
        ->assertHasNoErrors()
        ->assertSet('showApercu', false)
        ->assertDispatched('toast')
        ->set('onglet', 'journal')
        ->assertSee('Envoyée')
        ->assertSee('compta@sahel-import.tn');

    expect(Relance::query()->sole()->message)->toBe('Merci de régler 58,100 TND.');
});

it('réserve les relances à l’admin', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('relances.index'))->assertForbidden();
    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('relances.index'))->assertForbidden();
    $this->actingAs($this->admin);
    $this->get(route('relances.index'))->assertOk()->assertSee('Factures en retard');
});
