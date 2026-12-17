<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler L5 â€” configurÃ©, dÃ©couplÃ© du planning L4, et activÃ© par la
| tÃ¢che Windows "l5-scheduler" (voir deploy/workers/).
|--------------------------------------------------------------------------
*/

// Decouverte autonome : intervalle configurable (defaut 5 min).
Schedule::command('l5:videos:discover')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Resolution des URLs encore absentes chez L4.
Schedule::job(new \App\Jobs\ResolveVideoUrl())
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Publication des posts dus (leur programmation L5 propre).
Schedule::command('l5:publish')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Recherche des publications non confirmees (reponses perdues).
Schedule::command('l5:retry --limit=5')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Refresh des tokens proches de l'expiration (renouvelables documentes).
Schedule::job(new \App\Jobs\RefreshSocialTokens())
    ->hourly()
    ->withoutOverlapping();

// Reconciliation / catch-up (videos manquantes, changements de planning L4).
Schedule::command('l5:videos:reconcile')
    ->cron(sprintf('0 */%d * * *', max(1, (int) config('ytauto.discovery.reconcile_every_hours', 6))))
    ->withoutOverlapping()
    ->onOneServer();

// Sante des comptes sociaux + metriques documentees.
Schedule::command('l5:accounts:check')->everySixHours();
Schedule::command('l5:analytics:sync')->dailyAt('02:30');

// Nettoyage : purge des liens expires > 90 jours (conservation des clics).
Schedule::call(function () {
    \App\Models\TrackingLink::where('expires_at', '<', now()->subDays(90))->update(['is_active' => false]);
})->weeklyOn(1, '03:00');

