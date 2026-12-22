<?php

use App\Enums\Role;
use App\Enums\StatutCourrier;
use App\Livewire\Courrier\CourrierIndex;
use App\Models\Client;
use App\Models\Courrier;
use App\Notifications\CourrierRecu;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->actingAs(userWithRole(Role::Accueil));
    $this->client = Client::factory()->create(['raison_sociale' => 'Sahel Import', 'email' => 'hela@sahel.tn']);
});

it('enregistre une réception et prévient le client par e-mail', function () {
    Livewire::test(CourrierIndex::class)
        ->set('client_id', (string) $this->client->id)
        ->set('typeRecu', 'recommande')
        ->set('expediteur', 'Recette des finances')
        ->set('notifier', true)
        ->call('enregistrer')
        ->assertHasNoErrors()
        ->assertSet('client_id', '')
        ->assertSee('Sahel Import');

    $courrier = Courrier::query()->sole();
    expect($courrier->statut)->toBe(StatutCourrier::Recu)
        ->and($courrier->recu_le->isToday())->toBeTrue()
        ->and($courrier->notifie_le)->not->toBeNull();

    Notification::assertSentOnDemand(CourrierRecu::class, function (CourrierRecu $n, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $n->toMail($notifiable);

        return array_key_first($notifiable->routes['mail']) === 'hela@sahel.tn'
            && str_contains(implode(' ', $mail->introLines), 'Recette des finances');
    });
});

it('n’envoie rien sans demande ou sans adresse e-mail', function () {
    $sansMail = Client::factory()->create(['email' => null]);

    Livewire::test(CourrierIndex::class)
        ->set('client_id', (string) $this->client->id)->set('notifier', false)->call('enregistrer')
        ->set('client_id', (string) $sansMail->id)->set('notifier', true)->call('enregistrer')
        ->assertHasNoErrors();

    expect(Courrier::query()->count())->toBe(2);
    Notification::assertNothingSent();
});

it('refuse une date de réception future et un type inconnu', function () {
    Livewire::test(CourrierIndex::class)
        ->set('client_id', (string) $this->client->id)
        ->set('typeRecu', 'pigeon')
        ->set('recu_le', today()->addDay()->toDateString())
        ->call('enregistrer')
        ->assertHasErrors(['typeRecu', 'recu_le']);
});

it('marque un courrier remis, puis une sélection, et filtre par statut', function () {
    [$a, $b, $c] = Courrier::factory()->count(3)->create(['client_id' => $this->client->id]);

    Livewire::test(CourrierIndex::class)
        ->call('remettre', $a->id)
        ->set('selection', [$b->id, $c->id])
        ->call('remettreSelection')
        ->assertSet('selection', []);

    expect(Courrier::query()->where('statut', 'remis')->count())->toBe(3)
        ->and($a->refresh()->remis_le->isToday())->toBeTrue();
});

it('annule une remise par erreur', function () {
    $m = Courrier::factory()->remis()->create(['client_id' => $this->client->id]);

    Livewire::test(CourrierIndex::class)->set('statut', 'remis')->call('annulerRemise', $m->id);

    expect($m->refresh()->statut)->toBe(StatutCourrier::Recu)->and($m->remis_le)->toBeNull();
});

it('laisse le comptable consulter le courrier sans le gérer', function () {
    $m = Courrier::factory()->create(['client_id' => $this->client->id]);
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(CourrierIndex::class)->assertOk()->assertSee('Sahel Import')
        ->call('remettre', $m->id)->assertForbidden();
});
