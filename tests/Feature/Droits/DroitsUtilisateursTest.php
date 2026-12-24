<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Users\UserIndex;
use App\Models\Client;
use App\Models\User;
use App\Services\DroitsUtilisateurs;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
    $this->actingAs($this->admin);
});

it('a un libellé et une description pour chaque droit', function () {
    foreach (Permission::cases() as $p) {
        expect($p->label())->not->toBe($p->value)->not->toContain('droits.')
            ->and($p->description())->not->toBe($p->value);
    }
});

it('donne à chaque rôle les mêmes accès qu’avant, nouveaux droits compris', function () {
    $admin = $this->admin;
    foreach (Permission::personnel() as $p) {
        expect($admin->can($p->value))->toBeTrue($p->value);
    }
    $comptable = userWithRole(Role::Comptable);
    expect($comptable->can(Permission::ReglementsSupprimer->value))->toBeTrue()
        ->and($comptable->can(Permission::ComptabiliteExporter->value))->toBeTrue()
        ->and($comptable->can(Permission::FacturesAnnuler->value))->toBeFalse()
        ->and($comptable->can(Permission::AvisGerer->value))->toBeFalse();
    $accueil = userWithRole(Role::Accueil);
    expect($accueil->can(Permission::BureauxGerer->value))->toBeTrue()
        ->and($accueil->can(Permission::SallesGerer->value))->toBeFalse()
        ->and($accueil->can(Permission::FacturesVoir->value))->toBeFalse();
});

it('ajoute un droit à un utilisateur sans changer les autres membres du rôle', function () {
    $marie = userWithRole(Role::Accueil);
    $sami = userWithRole(Role::Accueil);

    app(DroitsUtilisateurs::class)->appliquer($marie, [
        ...app(DroitsUtilisateurs::class)->duRole($marie), Permission::FacturesVoir->value,
    ], $this->admin);

    expect($marie->fresh()->can(Permission::FacturesVoir->value))->toBeTrue()
        ->and($sami->fresh()->can(Permission::FacturesVoir->value))->toBeFalse();
    $this->actingAs($marie->fresh())->get(route('factures.index'))->assertOk();
    $this->actingAs($sami->fresh())->get(route('factures.index'))->assertForbidden();
});

it('retire un droit du rôle : refusé par la policy, la route et le menu', function () {
    $compta = userWithRole(Role::Comptable);
    $droits = app(DroitsUtilisateurs::class);
    $droits->appliquer($compta, array_values(array_diff($droits->duRole($compta), [
        Permission::JournauxVoir->value, Permission::ReglementsSupprimer->value,
    ])), $this->admin);

    $compta = $compta->fresh();
    expect($compta->can(Permission::JournauxVoir->value))->toBeFalse()
        ->and($compta->can(Permission::ReglementsGerer->value))->toBeTrue()
        ->and($compta->permissions_retirees)->toEqualCanonicalizing([Permission::JournauxVoir->value, Permission::ReglementsSupprimer->value])
        ->and($droits->ecarts($compta))->toBe(['ajoutes' => 0, 'retires' => 2]);
    $this->actingAs($compta)->get(route('journal.index'))->assertForbidden();
    $this->actingAs($compta)->get(route('dashboard'))->assertOk()->assertDontSee(route('journal.index'));

    // Journal d'audit.
    $log = Activity::query()->where('subject_id', $compta->id)->latest('id')->first();
    expect($log->description)->toBe(__('droits.log.updated'))
        ->and($log->properties['retires'])->toContain(Permission::JournauxVoir->value);
});

it('sépare les actions sensibles : supprimer un client sans pouvoir le créer, et l’inverse', function () {
    $client = Client::factory()->create();
    $agent = userWithRole(Role::Admin);
    $droits = app(DroitsUtilisateurs::class);
    $droits->appliquer($agent, array_values(array_diff($droits->duRole($agent), [Permission::ClientsSupprimer->value])), $this->admin);

    $agent = $agent->fresh();
    expect($agent->can('update', $client))->toBeTrue()
        ->and($agent->can('delete', $client))->toBeFalse();
});

it('revient aux droits du rôle et efface les ajustements au changement de rôle', function () {
    $user = userWithRole(Role::Accueil);
    $droits = app(DroitsUtilisateurs::class);
    $droits->appliquer($user, [Permission::FacturesVoir->value, Permission::CourrierVoir->value], $this->admin);
    expect($droits->ecarts($user->fresh())['retires'])->toBeGreaterThan(0);

    Livewire::test(UserIndex::class)
        ->call('edit', $user->id)
        ->set('form.role', Role::Comptable->value)
        ->call('save');

    $user = $user->fresh();
    expect($droits->ecarts($user))->toBe(['ajoutes' => 0, 'retires' => 0])
        ->and($user->can(Permission::JournauxVoir->value))->toBeTrue();
});

it('protège la gestion des utilisateurs : ni soi-même ni le dernier gestionnaire', function () {
    $droits = app(DroitsUtilisateurs::class);
    $sans = array_values(array_diff($droits->duRole($this->admin), [Permission::UtilisateursGerer->value]));

    expect(fn () => $droits->appliquer($this->admin, $sans, $this->admin))
        ->toThrow(DomainException::class, __('droits.errors.self_users'));

    // Un second admin ne peut pas retirer ce droit au seul autre gestionnaire actif... s'il le perd lui-même ensuite.
    $autre = userWithRole(Role::Admin);
    $droits->appliquer($autre, $sans, $this->admin);
    expect($autre->fresh()->can(Permission::UtilisateursGerer->value))->toBeFalse();
    expect(fn () => $droits->appliquer($this->admin, $sans, $autre->fresh()))
        ->toThrow(DomainException::class, __('droits.errors.last_manager'));

    // Désactiver le dernier gestionnaire est refusé.
    expect($autre->fresh()->can('deactivate', $this->admin))->toBeFalse();
});

it('ne s’applique pas aux comptes du portail client', function () {
    $client = User::factory()->create(['client_id' => Client::factory()->create()->id]);
    $client->assignRole(Role::Client->value);

    expect(fn () => app(DroitsUtilisateurs::class)->appliquer($client, [Permission::FacturesVoir->value], $this->admin))
        ->toThrow(DomainException::class);
});

it('affiche la grille des droits et enregistre depuis la page Utilisateurs', function () {
    $user = userWithRole(Role::Accueil, ['name' => 'Marie Accueil']);

    Livewire::test(UserIndex::class)
        ->call('ouvrirDroits', $user->id)
        ->assertSet('showDroitsDrawer', true)
        ->assertSee(__('droits.title', ['name' => 'Marie Accueil']))
        ->assertSee(__('droits.rubriques.facturation'))
        ->assertSee('Gérer les avis d’échéance')->assertSee('Émettre, envoyer par e-mail, annuler.')
        ->set('droitsCoches', [Permission::CourrierVoir->value, Permission::CourrierGerer->value, Permission::FacturesVoir->value])
        ->assertSee(__('droits.legend.added'))
        ->call('enregistrerDroits')
        ->assertHasNoErrors()
        ->assertSet('showDroitsDrawer', false)
        ->assertSee(__('droits.adjusted', ['plus' => 1, 'moins' => count(Role::Accueil->permissions()) - 2]));

    $user = $user->fresh();
    expect($user->can(Permission::FacturesVoir->value))->toBeTrue()
        ->and($user->can(Permission::BureauxGerer->value))->toBeFalse();

    Livewire::test(UserIndex::class)
        ->call('ouvrirDroits', $user->id)
        ->call('droitsDuRole')
        ->call('enregistrerDroits');
    expect(app(DroitsUtilisateurs::class)->ecarts($user->fresh()))->toBe(['ajoutes' => 0, 'retires' => 0]);
});

it('réserve l’ajustement des droits aux gestionnaires des utilisateurs', function () {
    $user = userWithRole(Role::Accueil);
    $this->actingAs(userWithRole(Role::Comptable));
    Livewire::test(UserIndex::class)->assertForbidden();
});
