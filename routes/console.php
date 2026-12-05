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
