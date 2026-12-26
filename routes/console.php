<?php

use App\Services\Exploitation\Diagnostic;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Relances automatiques des impayés : désactivées par défaut (CITYWORK_RELANCES_AUTO=true).
Schedule::command('citywork:relances')
    ->dailyAt((string) config('citywork.relances.heure', '08:00'))
    ->timezone('Africa/Tunis')
    ->when(fn () => (bool) config('citywork.relances.automatique'))
    ->withoutOverlapping()
    ->onOneServer();

// Avis d'échéance : émis et envoyés N jours avant le mois (réglage de la fiche du centre).
Schedule::command('citywork:avis-echeance')
    ->dailyAt((string) config('citywork.avis.heure', '07:00'))
    ->timezone('Africa/Tunis')
    ->withoutOverlapping()
    ->onOneServer();

// Dossiers de domiciliation : relance des pièces manquantes ou à renouveler (si activée).
Schedule::command('citywork:dossiers')
    ->dailyAt((string) config('citywork.relances.heure', '08:00'))
    ->timezone('Africa/Tunis')
    ->when(fn () => (bool) config('citywork.dossier.relance_automatique'))
    ->withoutOverlapping()
    ->onOneServer();

// Carnets flex : rappel avant l'expiration d'un carnet qui garde un solde.
Schedule::command('citywork:carnets')
    ->dailyAt((string) config('citywork.relances.heure', '08:00'))
    ->timezone('Africa/Tunis')
    ->withoutOverlapping()
    ->onOneServer();

// Prospects : rappel la veille des visites des locaux prévues le lendemain.
Schedule::command('citywork:visites')
    ->dailyAt((string) config('citywork.prospects.heure_rappel', '10:00'))
    ->timezone('Africa/Tunis')
    ->withoutOverlapping()
    ->onOneServer();

// Dépenses récurrentes du mois, préparées à confirmer.
Schedule::command('citywork:depenses')
    ->dailyAt('01:00')
    ->timezone('Africa/Tunis')
    ->withoutOverlapping()
    ->onOneServer();

// Retenues à la source du mois écoulé : fichier TEJ préparé, puis rappel avant l'échéance.
Schedule::command('citywork:tej')
    ->dailyAt((string) config('tej.heure', '06:00'))
    ->timezone('Africa/Tunis')
    ->withoutOverlapping()
    ->onOneServer();

// Rapport de direction du mois écoulé : le 1er du mois (rattrapé jusqu'au 7 en cas d'arrêt).
Schedule::command('citywork:rapport-direction')
    ->dailyAt((string) config('citywork.direction.heure', '08:00'))
    ->timezone('Africa/Tunis')
    ->when(fn () => (bool) config('citywork.direction.rapport_actif'))
    ->withoutOverlapping()
    ->onOneServer();

// Registre des visiteurs : clôture de la veille (non venus, départs non pointés), anonymisation.
Schedule::command('citywork:visiteurs')
    ->dailyAt('00:30')
    ->timezone('Africa/Tunis')
    ->withoutOverlapping()
    ->onOneServer();

// El Fatoora (TTN) : consultation des pièces déposées et reprise des envois.
Schedule::command('citywork:elfatoora')
    ->cron('*/'.max(1, (int) config('citywork.elfatoora.consultation_minutes', 5)).' * * * *')
    ->when(fn () => (bool) config('citywork.elfatoora.actif'))
    ->withoutOverlapping()
    ->onOneServer();

// Témoin de fonctionnement du planificateur (lu par citywork:diagnostic).
Schedule::call(fn () => Cache::forever(Diagnostic::CLE_PLANIFICATEUR, time()))
    ->name('citywork:temoin-planificateur')
    ->everyMinute();

// Sauvegarde automatique : la commande vérifie l'échéance réglée (quotidienne ou
// hebdomadaire, à l'heure choisie dans Paramètres → Sauvegardes).
Schedule::command('citywork:sauvegarder', ['--auto'])
    ->everyFifteenMinutes()
    ->withoutOverlapping(180)
    ->onOneServer();

// Ménage quotidien : tâches en échec de plus de 30 jours.
Schedule::command('queue:prune-failed', ['--hours' => 720])->daily();

// Paiements en ligne restés en attente (client parti avant le retour, notification perdue).
Schedule::command('citywork:paiements')
    ->everyFifteenMinutes()
    ->when(fn () => (bool) config('citywork.paiement.actif'))
    ->withoutOverlapping();
