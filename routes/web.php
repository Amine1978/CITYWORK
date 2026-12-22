<?php

use App\Enums\Permission;
use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Centre\EditCentre;
use App\Livewire\Dashboard;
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
