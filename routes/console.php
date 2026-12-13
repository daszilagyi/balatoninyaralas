<?php

use Illuminate\Support\Facades\Schedule;

/*
| Ütemező: a cPanel cron percenként futtatja a `schedule:run`-t.
| Megosztott tárhelyen nincs állandó worker: percenként feldolgozzuk a sort,
| és kilépünk, ha üres (max. 50 mp, átfedés nélkül).
*/

// A percben esedékes programtervek (PDF) a sor feldolgozása előtt kerüljenek a sorba.
Schedule::command('plan:send')->everyMinute()->withoutOverlapping();

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

/*
| Hírlevél: a még át nem adott, hozzájárulást adó leadek (MailerLite) – pótlás és újrapróbálás.
| Beállított kapcsolat nélkül nem csinál semmit.
*/

Schedule::command('newsletter:sync')->everyFifteenMinutes()->withoutOverlapping();

/*
| Megőrzés: a 12 hónapnál régebbi leadek (és a 30 napnál régebbi tesztkitöltések)
| törlése – LandingSubmission::prunable().
*/

Schedule::command('model:prune')->dailyAt('03:30');
