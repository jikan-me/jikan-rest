<?php

use App\Console\Commands\ReconcileSearch;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console schedule
|--------------------------------------------------------------------------
| Ported from the old Lumen App\Console\Kernel::$schedule.
|
| The indexers are staggered (they all used to start at 00:00 together) and
| guarded with withoutOverlapping(). onOneServer() makes a replicated
| deployment run each indexer on a single instance; it relies on a cache store
| shared by all instances (CACHE_DRIVER=redis). With a container-local store
| (the default `file`, or `array`) it only de-duplicates within one instance.
*/

// Update scheduled anime and current season data daily
// since they're airing, they're more prone to have their information updated
Schedule::command('indexer:anime-schedule')->dailyAt('00:10')->withoutOverlapping()->onOneServer();
Schedule::command('indexer:anime-current-season')->dailyAt('00:20')->withoutOverlapping()->onOneServer();

// Update common indexes daily
Schedule::command('indexer:common')->dailyAt('00:30')->withoutOverlapping()->onOneServer();
Schedule::command('indexer:genres')->dailyAt('00:40')->withoutOverlapping()->onOneServer();
Schedule::command('indexer:producers')->dailyAt('00:50')->withoutOverlapping()->onOneServer();
Schedule::command('indexer:anime-sweep')->dailyAt('01:00')->withoutOverlapping()->onOneServer();
Schedule::command('indexer:manga-sweep')->dailyAt('01:30')->withoutOverlapping()->onOneServer();

if (in_array(config('scout.reconcile'), ['audit', 'repair'], true)) {
    foreach (array_keys(ReconcileSearch::MODELS) as $family) {
        Schedule::command('search:reconcile '.$family.(config('scout.reconcile') === 'repair' ? ' --apply' : ''))->dailyAt('03:20')->withoutOverlapping()->onOneServer();
    }
}

if (config('jikan.metrics_token')) {
    Schedule::command('metrics:catalogue')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
}

if (config('jikan.recover_incremental')) {
    foreach (['anime', 'manga'] as $media) {
        Schedule::command("indexer:incremental $media --resume")->everyFifteenMinutes()->withoutOverlapping(30)->onOneServer()->runInBackground();
    }
}

if (config('jikan.editorial_sync')) {
    Schedule::command('indexer:news')->everyFifteenMinutes()->withoutOverlapping(60)->onOneServer();
    Schedule::command('indexer:articles')->hourlyAt(7)->withoutOverlapping(60)->onOneServer();
    Schedule::command('indexer:editorial-tags')->dailyAt('02:22')->withoutOverlapping(60)->onOneServer();
}
