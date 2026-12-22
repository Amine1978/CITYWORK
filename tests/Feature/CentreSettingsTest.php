<?php

use App\Enums\Role;
use App\Livewire\Centre\EditCentre;
use App\Models\Centre;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
    $this->actingAs($this->admin);
});

it('crée la fiche du centre avec des valeurs par défaut', function () {
    $centre = Centre::current();

    expect($centre->nom)->toBe('CITYWORK')
        ->and($centre->modele_facture)->toBe('classique')
        ->and($centre->cheque_retard_jours)->toBe(10)
        ->and(Centre::query()->count())->toBe(1);
});

it('enregistre la fiche, les informations libres et les filiales', function () {
    Livewire::test(EditCentre::class)
        ->set('form.nom', 'CITYWORK Lac')
        ->set('form.representant_legal', 'Nadia Ben Salah')
        ->set('form.matricule_fiscal', '1234567/A/M/000')
        ->set('form.adresse', 'Les Berges du Lac, Tunis')
        ->set('form.telephone', '+216 71 000 000')
        ->set('form.email', 'contact@citywork.tn')
        ->set('form.modele_facture', 'moderne')
        ->set('form.cheque_retard_jours', 12)
        ->call('addInfo')
        ->set('form.infos.0.cle', 'RIB')
        ->set('form.infos.0.valeur', 'TN59 1000')
        ->call('addInfo') // ligne vide : ignorée
        ->call('addFiliale')
        ->set('form.filiales.0.nom', 'CITYWORK Sfax')
        ->set('form.filiales.0.email', 'sfax@citywork.tn')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    $centre = Centre::query()->with('filiales')->sole();
    expect($centre->nom)->toBe('CITYWORK Lac')
        ->and($centre->modele_facture)->toBe('moderne')
        ->and($centre->cheque_retard_jours)->toBe(12)
        ->and($centre->infos)->toBe([['cle' => 'RIB', 'valeur' => 'TN59 1000']])
        ->and($centre->filiales)->toHaveCount(1)
        ->and($centre->filiales->first()->nom)->toBe('CITYWORK Sfax');

    $this->assertDatabaseHas('activity_log', ['log_name' => 'parametres', 'subject_id' => $centre->id]);
});

it('met à jour et supprime des filiales existantes', function () {
    $centre = Centre::current();
    $a = $centre->filiales()->create(['nom' => 'Sfax', 'position' => 0]);
    $b = $centre->filiales()->create(['nom' => 'Sousse', 'position' => 1]);

    Livewire::test(EditCentre::class)
        ->assertSet('form.filiales.0.nom', 'Sfax')
        ->set('form.filiales.0.nom', 'Sfax centre')
        ->call('removeFiliale', 1)
        ->call('save')
        ->assertHasNoErrors();

    expect($a->fresh()->nom)->toBe('Sfax centre')
        ->and($b->fresh())->toBeNull();
});

it('valide la fiche', function () {
    Livewire::test(EditCentre::class)
        ->set('form.nom', '')
        ->set('form.email', 'pas-un-email')
        ->set('form.modele_facture', 'fantaisie')
        ->set('form.cheque_retard_jours', 0)
        ->call('addFiliale')
        ->call('save')
        ->assertHasErrors([
            'form.nom' => 'required',
            'form.email' => 'email',
            'form.modele_facture' => 'in',
            'form.cheque_retard_jours' => 'min',
            'form.filiales.0.nom' => 'required',
        ]);
});

it('interdit la fiche du centre aux autres rôles', function (Role $role) {
    $this->actingAs(userWithRole($role));

    Livewire::test(EditCentre::class)->assertForbidden();
})->with([Role::Accueil, Role::Comptable]);
