<?php

use App\Enums\Role;
use App\Livewire\Formules\FormuleIndex;
use App\Models\Contrat;
use App\Models\Formule;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(userWithRole(Role::Admin));
});

it('crée une formule avec un prix annuel et une majoration décimale', function () {
    Livewire::test(FormuleIndex::class)
        ->call('create')
        ->set('form.nom', 'Domiciliation Premium')
        ->set('form.prix', '1 200,000')
        ->set('form.periode', 'annee')
        ->assertSee('100,000')
        ->set('form.majoration', '2,5')
        ->set('form.reserve_bureau', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showDrawer', false);

    $f = Formule::query()->where('nom', 'Domiciliation Premium')->sole();
    expect($f->prix->millimes)->toBe(1_200_000)
        ->and($f->majoration)->toBe(250)
        ->and($f->equivalentMensuel()->millimes)->toBe(100_000);
});

it('refuse un prix flottant mal formé, une majoration hors bornes et un nom en double', function () {
    Formule::factory()->create(['nom' => 'Coworking']);

    Livewire::test(FormuleIndex::class)
        ->call('create')
        ->set('form.nom', 'Coworking')
        ->set('form.prix', '12,3456')
        ->set('form.majoration', '150')
        ->call('save')
        ->assertHasErrors(['form.nom', 'form.prix', 'form.majoration']);
});

it('modifie une formule', function () {
    $f = Formule::factory()->create(['nom' => 'Bureau', 'prix' => 900_000]);

    Livewire::test(FormuleIndex::class)
        ->call('edit', $f->id)
        ->assertSet('form.prix', '900,000')
        ->set('form.prix', '950')
        ->call('save')
        ->assertHasNoErrors();

    expect($f->refresh()->prix->millimes)->toBe(950_000);
});

it('interdit de supprimer une formule utilisée', function () {
    $f = Formule::factory()->create();
    Contrat::factory()->create(['formule_id' => $f->id]);

    Livewire::test(FormuleIndex::class)
        ->call('confirmDelete', $f->id)
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('toast');

    expect(Formule::query()->whereKey($f->id)->exists())->toBeTrue();
});

it('supprime une formule inutilisée', function () {
    $f = Formule::factory()->create();

    Livewire::test(FormuleIndex::class)
        ->call('confirmDelete', $f->id)
        ->assertSet('showDeleteModal', true)
        ->call('delete');

    expect(Formule::query()->whereKey($f->id)->exists())->toBeFalse();
});

it('affiche les prix dans l’unité choisie et trie sur l’équivalent mensuel', function () {
    Formule::factory()->create(['nom' => 'Annuelle', 'prix' => 1_200_000, 'periode' => 'annee']);
    Formule::factory()->create(['nom' => 'Mensuelle', 'prix' => 90_000, 'periode' => 'mois']);

    Livewire::test(FormuleIndex::class)
        ->set('unite', 'annee')
        ->assertSee(Money::ofMillimes(1_080_000)->format(false))
        ->assertSeeInOrder(['Mensuelle', 'Annuelle'])
        ->set('unite', 'inconnue')
        ->assertSet('unite', 'mois');
});

it('laisse le comptable consulter sans modifier', function () {
    $f = Formule::factory()->create();
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(FormuleIndex::class)->assertOk()->assertDontSee(__('formules.new'))
        ->call('edit', $f->id)->assertForbidden();
});
