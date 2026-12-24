<?php

use App\Enums\Creneau;
use App\Enums\Role;
use App\Livewire\Centre\EditCentre;
use App\Models\Centre;
use App\Services\ComptesClients;
use App\Support\Money;
use App\Support\Parametres;
use App\Support\Totaux;
use Livewire\Livewire;

afterEach(fn () => Parametres::appliquer([]));

it('affiche les onglets et ouvre l’onglet demandé', function () {
    $this->actingAs(userWithRole(Role::Admin));

    $this->get(route('parametres', ['onglet' => 'facturation']))->assertOk()
        ->assertSee('Taux de TVA')->assertSee('Charte')->assertSee('Plan comptable');
    Livewire::withQueryParams(['onglet' => 'inconnu'])->test(EditCentre::class)->assertSet('onglet', 'centre');
});

it('enregistre les paramètres et les applique à toute l’application', function () {
    $this->actingAs(userWithRole(Role::Admin));

    Livewire::test(EditCentre::class)
        ->assertSet('parametres.tva', '19')->assertSet('parametres.timbre', '1,000')
        ->set('parametres.tva', '7,5')
        ->set('parametres.timbre', '1,5')
        ->set('parametres.echeance_jours', 30)
        ->set('parametres.compte_client_prefixe', '4110')
        ->set('parametres.matin_debut', '09:00')
        ->set('parametres.apres_midi_fin', '18:30')
        ->set('parametres.relances_automatique', true)
        ->call('save')->assertHasNoErrors()->assertDispatched('toast');

    $p = Centre::current()->fresh()->parametres;
    expect($p['tva'])->toBe(750)->and($p['timbre'])->toBe(1_500)->and($p['salles_matin'])->toBe(['09:00', '13:00'])
        // Appliqués immédiatement…
        ->and(Totaux::calculer([Money::parse('100')])->tva->millimes)->toBe(7_500)
        ->and(Totaux::calculer([Money::parse('100')])->timbre->millimes)->toBe(1_500)
        ->and(config('citywork.echeance_jours'))->toBe(30)
        ->and(Creneau::Matin->debut())->toBe('09:00')
        ->and(Creneau::ApresMidi->fin())->toBe('18:30')
        ->and(config('citywork.relances.automatique'))->toBeTrue()
        ->and(app(ComptesClients::class)->suivant())->toStartWith('4110');

    // … et au démarrage suivant (nouvelle requête, tâche planifiée).
    Parametres::appliquer([]);
    expect(config('citywork.tva_basis_points'))->toBe(1900);
    Parametres::appliquer();
    expect(config('citywork.tva_basis_points'))->toBe(750);
});

it('refuse des horaires incohérents et signale l’onglet en erreur', function () {
    $this->actingAs(userWithRole(Role::Admin));

    Livewire::test(EditCentre::class)
        ->set('parametres.matin_fin', '15:00')
        ->set('parametres.tva', 'abc')
        ->call('save')
        ->assertHasErrors(['parametres.apres_midi_debut', 'parametres.tva'])
        ->assertSet('onglet', 'facturation')
        ->assertSee('contient une erreur');

    expect(Centre::current()->fresh()->parametres)->toBeNull();
});

it('réserve les paramètres à l’administrateur', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('parametres'))->assertForbidden();
});
