<?php

use Illuminate\Support\Facades\Schedule;

// Relances automatiques des impayés : désactivées par défaut (CITYWORK_RELANCES_AUTO=true).
Schedule::command('citywork:relances')
    ->dailyAt((string) config('citywork.relances.heure', '08:00'))
    ->timezone('Africa/Tunis')
    ->when(fn () => (bool) config('citywork.relances.automatique'))
    ->withoutOverlapping()
    ->onOneServer();
