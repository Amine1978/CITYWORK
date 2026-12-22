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

// Témoin de fonctionnement du planificateur (lu par citywork:diagnostic).
Schedule::call(fn () => Cache::forever(Diagnostic::CLE_PLANIFICATEUR, time()))
    ->name('citywork:temoin-planificateur')
    ->everyMinute();

// Ménage quotidien : tâches en échec de plus de 30 jours.
Schedule::command('queue:prune-failed', ['--hours' => 720])->daily();
