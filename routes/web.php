<?php

use App\Enums\Permission;
use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Bureaux\BureauIndex;
use App\Livewire\Centre\EditCentre;
use App\Livewire\Clients\ClientIndex;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Contrats\ContratIndex;
use App\Livewire\Courrier\CourrierIndex;
use App\Livewire\Dashboard;
use App\Livewire\Devis\DevisIndex;
use App\Livewire\Devis\DevisShow;
use App\Livewire\Factures\FactureIndex;
use App\Livewire\Factures\FactureShow;
use App\Livewire\Formules\FormuleIndex;
use App\Livewire\Portal\PortalHome;
use App\Livewire\Profile\ProfilePage;
use App\Livewire\Users\UserIndex;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route(auth()->user()->homeRoute())
        : redirect()->route('login');
})->name('home');

Route::get('/invitation/{token}', AcceptInvitation::class)
    ->middleware(['guest', 'throttle:20,1'])
    ->name('invitation.accept');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profil', ProfilePage::class)->name('profile');

    // Back-office (personnel du centre).
    Route::middleware('staff')->group(function () {
        Route::get('/tableau-de-bord', Dashboard::class)
            ->middleware('permission:'.Permission::TableauDeBordVoir->value)
            ->name('dashboard');

        // Référentiels.
        Route::get('/clients', ClientIndex::class)
            ->middleware('permission:'.Permission::ClientsVoir->value)
            ->name('clients.index');
        Route::get('/clients/{client}', ClientShow::class)
            ->middleware('permission:'.Permission::ClientsVoir->value)
            ->name('clients.show');

        Route::get('/contrats', ContratIndex::class)
            ->middleware('permission:'.Permission::ContratsVoir->value)
            ->name('contrats.index');

        Route::get('/formules', FormuleIndex::class)
            ->middleware('permission:'.Permission::FormulesVoir->value)
            ->name('formules.index');

        Route::get('/bureaux', BureauIndex::class)
            ->middleware('permission:'.Permission::BureauxVoir->value)
            ->name('bureaux.index');

        Route::get('/courrier', CourrierIndex::class)
            ->middleware('permission:'.Permission::CourrierVoir->value)
            ->name('courrier.index');

        // Facturation.
        Route::get('/factures', FactureIndex::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('factures.index');
        Route::get('/factures/{facture}', FactureShow::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('factures.show');

        Route::get('/devis', DevisIndex::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('devis.index');
        Route::get('/devis/{devis}', DevisShow::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('devis.show');

        Route::get('/parametres/centre', EditCentre::class)
            ->middleware('permission:'.Permission::ParametresGerer->value)
            ->name('centre.edit');

        Route::get('/parametres/utilisateurs', UserIndex::class)
            ->middleware('permission:'.Permission::UtilisateursGerer->value)
            ->name('users.index');
    });

    // Portail client.
    Route::middleware('client')->prefix('portail')->name('portal.')->group(function () {
        Route::get('/', PortalHome::class)->name('home');
    });
});
