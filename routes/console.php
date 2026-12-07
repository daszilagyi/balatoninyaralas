<?php

use Illuminate\Support\Facades\Schedule;

/*
| Ütemező: a cPanel cron percenként futtatja a `schedule:run`-t.
| Megosztott tárhelyen nincs állandó worker: percenként feldolgozzuk a sort,
| és kilépünk, ha üres (max. 50 mp, átfedés nélkül).
*/

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

/*
| Megőrzés: a 12 hónapnál régebbi leadek (és a 30 napnál régebbi tesztkitöltések)
| törlése – LandingSubmission::prunable().
*/

Schedule::command('model:prune')->dailyAt('03:30');
