# CLAUDE.md – mybalatonholiday.com

> Claude Code minden indításkor beolvassa. Az első munkamenetben a lap alján lévő **„Első feladat”** részt add ki promptként.
>
> Domain: `mybalatonholiday.com` (a cPanel-tárhely fő domainje; a GitHub-repó neve: `balatoninyaralas`).
> Döntések utoljára frissítve: 2026-12-05.

## A projekt

Többnyelvű Balaton-környéki nyaralási oldal **saját szállásokkal**: szállások szezonális árakkal, programok és Balaton-kalauz, blog, ajánlatkérés. A tartalmat 1–3 nem fejlesztő szerkeszti a `/admin` felületen, a tartalom nagy részét Claude készíti piszkozatként egy saját MCP végponton (`/mcp`) keresztül.

Egy Laravel-alkalmazás, három bejárat, egy MySQL-adatbázis és médiatár:

- `/` – látogatói oldal: **előre generált statikus HTML** (lásd „Statikus HTML”)
- `/admin` – Filament admin (szerepkörök: adminisztrátor, szerkesztő)
- `/mcp` – Claude-nak szóló MCP szerver, OAuth-hitelesítéssel

Célok sorrendben: **gyors (mobilon) > tiszta többnyelvűség > Claude-ból publikálható > egyszerűen karbantartható.**
Az élesítés **a lehető leghamarabb**, MVP-vel (lásd „Ütemterv”).

## Stack

| Réteg | Választás |
| --- | --- |
| Backend | Laravel 13, PHP 8.4 (min. 8.3, `intl` kiterjesztéssel) |
| Adatbázis | MySQL / MariaDB 10.3+ élesen, SQLite helyben; a CI MySQL-en is futtat |
| Admin | Filament 5 |
| Frontend | Blade + Tailwind CSS (Vite), minimális Alpine.js csak ahol kell |
| Claude-integráció | `laravel/mcp` + `laravel/passport` (OAuth a claude.ai connectorhoz) |
| Média | `spatie/laravel-medialibrary` + `filament/spatie-laravel-media-library-plugin` |
| Sor / ütemező | `database` queue driver, cronból futtatott `schedule:run` |
| Tesztek | Pest |
| Fejlesztői eszköz | `laravel/boost` (csak `--dev`; verzióhelyes dokumentáció Claude Code-nak) |
| CI/CD | GitHub Actions → tar-csomag SSH-n a tarhely.eu-ra (megosztott tárhely, cPanel; a szerveren nincs rsync) |

Jóváhagyott függőségek indoklása: Passport – a claude.ai egyéni connectorai OAuth-ot várnak, a `laravel/mcp` erre épít; medialibrary – képkonverziók (WebP/AVIF, méretek) és Filament-integráció saját kód helyett.

Tiltott: jQuery, nehéz JS-keretrendszer (React/Vue/Livewire a frontend oldalon), Node.js a szerveren, felesleges Composer/npm csomag. Új függőség csak indoklással, a PR leírásában.

## Parancsok

```bash
composer install && npm install
php artisan migrate:fresh --seed   # helyi adatbázis újraépítése
php artisan serve                  # vagy Laravel Herd
npm run dev                        # Vite fejlesztői szerver
npm run build                      # éles asset build
php artisan site:build             # teljes statikus HTML újragenerálás
php artisan test                   # Pest tesztek – minden változtatás után
./vendor/bin/pint                  # kódstílus
```

## Konvenciók

### Mappaszerkezet

- Szabványos Laravel-struktúra, nincs saját „modules” réteg.
- Filament: `app/Filament/Resources/<Modell>Resource`.
- MCP: `app/Mcp/Servers/`, `app/Mcp/Tools/` – egy eszköz egy osztály.
- Blade: `resources/views/layouts/`, `resources/views/pages/`, `resources/views/components/`.
- Domain-logika `app/Actions/` osztályokban (`SaveDraft`, `PublishContent`, `ArchiveContent`, `RestoreRevision`, `BuildStaticPages` …), hogy az admin és az MCP **ugyanazt** hívja. Filament és MCP-eszköz közvetlenül nem ír a modellbe.

### Többnyelvűség

- Nyelvek: `hu` (alap, előtag nélkül), `en`, `de`; később `pl`. A lista a `config/site.php`-ban él, sehol máshol nincs beégetve.
- Fordítható mezők JSON oszlopban, nyelvkulccsal: `title->hu`, `title->en`. Az adminban nyelvenkénti fülek, dot notationnel (`title.hu`).
- **Nincs nyelvi visszaesés a tartalomban**: ha egy tartalom adott nyelven nincs teljesen kitöltve (minden kötelező mező), azon a nyelven 404. Félig magyar német oldal nem létezhet.
- **A magyar nyelv kötelező**: magyar változat nélkül tartalom nem publikálható.
- A felületi szövegek (gombok, menük, felszereltség-nevek) `lang/<nyelv>.json` fájlokban.
- Időzóna: `Europe/Budapest`.

#### URL-ek és slugok

- Szekció-előtagok nyelvenként a `config/site.php` → `sections` alatt:

  | Szekció | hu | en | de |
  | --- | --- | --- | --- |
  | Szállások | `szallasok` | `accommodation` | `unterkuenfte` |
  | Programok/kalauz | `programok` | `things-to-do` | `ausfluege` |
  | Blog | `blog` | `blog` | `blog` |
  | Ajánlatkérés | `ajanlatkeres` | `enquiry` | `anfrage` |

  Példa: `/szallasok/napfeny-villa`, `/en/accommodation/sunshine-villa`, `/de/unterkuenfte/villa-sonnenschein`. Az általános oldalak a gyökérben: `/{slug}`, `/en/{slug}`.
- A slugokat a `url_slugs` tábla tárolja: `locale`, `path` (előtag nélküli teljes út), `sluggable` (morph), `is_current`, egyedi index `(locale, path)`. Az útvonal-feloldás ebből a táblából dolgozik (indexelt, gyors).
- Slug a címből készül (`Str::slug($cim, '-', $nyelv)`, így a német `ä` → `ae`), a szerkesztő felülírhatja. A `url_slugs` sor **publikáláskor** jön létre.
- **Slugváltáskor** a régi sor megmarad `is_current = false`-szal, és **301**-gyel átirányít az aktuálisra. Linkek nem törnek el.
- Foglalt slugok (nem használhatók oldal-slugként): a nyelvkódok, a szekció-előtagok, `admin`, `mcp`, `oauth`, `storage`, `build`, `static`, `livewire`, `filament`, `up`, `sitemap.xml`, `robots.txt`. Validáció az Actionben.

#### Nyelvváltó és hreflang

- A nyelvváltó **mindig minden aktív nyelvet mutat**: ha a tartalom publikált az adott nyelven, a fordítására visz, ha nem, akkor az adott nyelv főoldalára. Az aktuális nyelv `aria-current`.
- `hreflang` alternate link **csak a ténylegesen publikált fordításokra**; `x-default` → a magyar változat. `<html lang>` minden oldalon. Nincs IP- vagy böngészőnyelv-alapú átirányítás.

### Tartalom, piszkozat, verziók

- Szerkesztés **Filament RichEditorral** (HTML). Mentéskor a HTML engedélylistás tisztításon megy át (`symfony/html-sanitizer`, a Filament már hozza): csak címsorok (h2–h4), bekezdés, lista, link, félkövér/dőlt, idézet. Az MCP-ről érkező HTML ugyanezen megy át. A RichEditorban kép-feltöltés nincs; képek a médiatárból, külön mezőkben (hero, galéria), hogy mindig legyen `srcset`.
- Állapot (`status` enum): `draft` (még sosem volt publikálva), `published`, `archived`.
- **Élő változat + munkapéldány**: az élő mezők a tábla oszlopaiban vannak, a szerkesztés alatt álló változat a `draft` JSON oszlopban. Mentés (admin vagy MCP) **csak a `draft`-ot írja**, az élő oldal változatlan marad. Publikálás: `draft` → élő oszlopok, `draft = null`, `url_slugs` frissül, statikus HTML újragenerálódik.
- **Publikálás egyben**: egy publikálás minden kitöltött nyelvet élesít. A nem teljes nyelvek nem kerülnek ki (azokon 404).
- Verziótörténet: polimorf `revisions` tábla (`revisionable`, `data` pillanatkép, `event`: saved/published/archived/restored, `actor_type`: user/mcp, `actor_id`, `created_at`). Bármely verzió visszatölthető a `draft`-ba.
- Törlés: az adminban csak adminisztrátor törölhet; MCP-n keresztül **nincs törlés, csak archiválás**.
- Modulok:
  - **Oldalak**: cím, slug, hero kép, törzs (RichEditor), meta leírás, `is_home`.
  - **Szállások** (saját): név, slug, rövid leírás, törzs, férőhely, hálószobák, fürdők, alapterület, felszereltség (listából), cím, település, koordináta, távolság a parttól, hero kép + galéria, NTAK regisztrációs szám, bejelentkezés/kijelentkezés ideje, házirend. **Szezonális árak** külön táblában: `accommodation_id`, `name` (json), `starts_on`, `ends_on`, `price_per_night_huf`, `price_per_night_eur`, `min_nights`. Magyar oldalon HUF, en/de oldalon EUR; mindkét árat kézzel adja meg a szerkesztő (nincs árfolyam-API). Strukturált adat: `VacationRental`/`LodgingBusiness`.
  - **Programok/kalauz**, **Blog**: cím, slug, hero kép, törzs, meta, (blog) megjelenés dátuma.
  - **Ajánlatkérés** *(javaslat, megerősítésre vár)*: név, e-mail, telefon, szállás, érkezés–távozás, fő, üzenet, adatkezelési hozzájárulás. Adatbázisba ment + e-mail a beállításokban megadott címre; 12 hónap után automatikusan törlődik. Honeypot + rate limit + `Origin` ellenőrzés (a CSRF-token statikus oldalon nem használható, ezért ez az útvonal kivétel a CSRF alól).
  - **Média**: központi `Image` modell (egy fájl / rekord, medialibrary), nyelvenkénti `alt` JSON-ban, konverziók 480/768/1200/1920 px WebP, plusz AVIF ha a szerver GD/Imagick támogatja (futáskor ellenőrizve). Konverzió sorban (cron).
  - **SEO**: meta cím/leírás, OG kép nyelvenként, `sitemap.xml` hreflanggal, strukturált adat.
  - **Beállítások**: menük, lábléc, kapcsolat, ajánlatkérés címzettje, IFA-szöveg.

### Statikus HTML

- A látogatói oldalak publikáláskor **fájlba generálódnak**: `public/static/<nyelv-előtag>/<út>/index.html`. A `public/.htaccess` először ezt szolgálja ki, ha létezik; ha nem, a kérés a Laravelhez megy (404, 301, ajánlatkérés POST).
- Publikáláskor az érintett tartalom saját oldalai **azonnal** (szinkron) újragenerálódnak; a listák, a főoldal, a menü és a `sitemap.xml` **sorban** (cron, ≤ 1 perc). Beállítás/menü módosítása teljes újragenerálást indít (`BuildStaticPages`, `ShouldBeUnique`).
- Telepítéskor az Actions `php artisan site:build`-et futtat (a `static/` mappa kiadásonként újraépül).
- Statikus oldalon nincs session, CSRF-token, személyre szabott tartalom.

### Sebesség és mobil

Célok mobilon: LCP < 2,0 s, INP < 200 ms, CLS < 0,05, első betöltés < 500 KB, PageSpeed mobil 90+.

- Mobile-first: minden sablon először 375 px-re készül; nincs vízszintes görgetés.
- Képek: `srcset`, AVIF/WebP, `loading="lazy"` (a hero kivétel, az előtöltve), mindig `width`/`height`.
- Betűtípus saját tárhelyről, max. 2 vágat, `font-display: swap`.
- CSS < 30 KB; JS csak ahol tényleg kell.
- Harmadik fél szkriptje (analitika, térkép, chat) csak hozzájárulás vagy kattintás után töltődik.
- Érintési célterület ≥ 44 px, alapbetű 16 px, WCAG AA kontraszt, billentyűzettel bejárható menü.

### Indexelés

- `config/site.php` → `indexable` (env `SITE_INDEXABLE`, alapból `false`). Amíg `false`: `<meta name="robots" content="noindex, nofollow">` és `robots.txt`: `Disallow: /`.
- Élesítés előtt az éles oldal `SITE_INDEXABLE=false`, és opcionálisan jelszóval védett (GitHub secret: `BASIC_AUTH_USER` + `BASIC_AUTH_PASSWORD`).

### Felhasználók és jogosultság

- Belépés: csak az `ADMIN_EMAILS` (env) listában szereplő e-mail léphet be (`FilamentUser::canAccessPanel`) – ez a kemény kapu.
- Szerepkör: `users.role` enum (`admin`, `editor`), külső csomag nélkül.
  - `editor`: tartalmat szerkeszt, **publikál**, archivál, médiát kezel.
  - `admin`: ugyanez + felhasználók, beállítások, törlés, MCP-publikálási jog kiosztása.
- `users.mcp_can_publish` (bool): az adott felhasználó nevében kapcsolódó Claude használhatja-e a `publikalas` eszközt.

### MCP végpont (`/mcp`)

- Hitelesítés: **OAuth 2.1** (Passport, a `laravel/mcp` OAuth-útvonalaival). A connector hozzáadásakor a felhasználó a saját admin-fiókjával jelentkezik be és hagyja jóvá; a token az ő nevében dolgozik. Helyi teszthez Passport personal access token.
- A pontos `laravel/mcp`/Passport API-t implementáláskor a Boost dokumentációkeresőjével ellenőrizd, ne emlékezetből.

Eszközök (magyar nevek, a Pelso Landing connector mintájára):

| Eszköz | Feladat |
| --- | --- |
| `szabalyok` | Tartalomtípusok, mezők, engedélyezett HTML, hosszkorlátok, hangnem – Claude mentés előtt olvassa |
| `tartalom_lista` | Tartalmak listája típussal, nyelvekkel és állapottal |
| `tartalom_lekeres` | Egy tartalom minden nyelven (élő + munkapéldány) |
| `tartalom_mentes` | Létrehozás/módosítás, **mindig a munkapéldányba** (`draft`) |
| `forditas_mentes` | Egy nyelv mentése meglévő tartalom munkapéldányába |
| `kep_feltoltes`, `kepek_listaja` | Médiatár, nyelvenkénti alt szöveggel |
| `publikalas` | Csak ha a felhasználónál `mcp_can_publish = true` |

Szabályok: minden hívás naplózva (`mcp_logs`: felhasználó, eszköz, paraméterek összefoglalója, eredmény, idő); MCP-n keresztül nincs törlés, csak archiválás; minden módosítás verzióként visszavonható.

### Tesztelés és minőség

- **Minden új funkcióhoz Pest teszt.** Commit előtt `php artisan test` és `./vendor/bin/pint` zöld.
- Kötelezően tesztelendő: nyelvi útvonalak és 404 hiányzó fordításnál, 301 régi slugra, foglalt slugok, hreflang és nyelvváltó, piszkozat nem látszik élőben, publikálás után statikus fájl készül, admin-jogosultság és szerepkörök, MCP-eszközök (jogosultság + munkapéldány + napló).
- A CI a teszteket SQLite-on **és** MySQL-en is futtatja (JSON-lekérdezések eltérnek).
- Kis, egy célú commitok; ágakon dolgozz, PR-rel. A `main` ágra közvetlenül ne pushold.

### Biztonság – amit soha

- Éles szerverhez, éles adatbázishoz **nem nyúlsz**; nem futtatsz `ssh`, `rsync`, `scp` parancsot a tárhely felé. Telepíteni csak a GitHub Actions telepít.
- `.env`, jelszó, token, SSH-kulcs, OAuth-kulcs nem kerül a repóba; titkok csak GitHub Secrets-ben és a szerver `.env`-jében.
- `APP_DEBUG=false` élesen; hibaüzenetben nem szivárog adat.

## Telepítés (tájékoztató, Claude Code nem futtatja)

- **Egyetlen környezet: éles** (nincs staging – döntés: 2026-12-05). Telepítés **csak GitHub Release közzétételével** (a `main`-ről), vagy kézi indítással a `main`-ről/tagről. Minden telepítés előtt automatikus adatbázis-mentés (`shared/backups`, utolsó 10). Részletek és egyszeri beállítás: `docs/telepites.md`.
- Actions lépései (`.github/workflows/deploy.yml`, előtte a `tests.yml` SQLite + MySQL + MariaDB): `composer install --no-dev`, `npm run build`, `filament:assets`, tar-csomag SSH-n egy új `releases/<dátum>` mappába, majd `.github/scripts/activate-release.sh`: `shared/.env` + `shared/storage` bekötése, adatbázis-mentés, `php artisan migrate --force`, `optimize`, `php artisan site:build`, `current` symlink átfordítása (leállás nélkül, visszagörgethető, az utolsó 5 kiadás marad).
- A repó nyilvános, így az Actions-napló is: telepítéskor jelszó vagy `.env`-tartalom nem kerülhet a kimenetre.
- Dokumentumgyökér: `current/public`; `storage/` és `.env` a kiadásokon kívül, közös mappában.
- Cron (cPanel): `* * * * * /opt/cpanel/ea-php84/root/usr/bin/php <út>/current/artisan schedule:run` (a sima `php` a tárhelyen 8.1!). Az ütemező percenként `queue:work --stop-when-empty --max-time=50`-et futtat `withoutOverlapping()`-gal, naponta törli a lejárt ajánlatkéréseket.
- Mentés: napi `mysqldump` (14 nap), heti külső mentés.

## Ütemterv – MVP-vel minél előbb élesíteni

1. **Alapok**: Laravel + Filament, oldalak (hu, en), `url_slugs`, munkapéldány + verziók, szerepkörök, statikus HTML-generálás
2. **CI/CD** (staging nélkül, közvetlenül élesre, élesítésig noindex + opcionális jelszó)
3. **Szállások + szezonális árak, média, ajánlatkérés**
4. **MCP alap**: `szabalyok`, `tartalom_lista`, `tartalom_lekeres`, `tartalom_mentes`, `forditas_mentes`, `kep_feltoltes`, `kepek_listaja` – a tartalomfeltöltés ezzel gyorsul
5. **Design** (jóváhagyott minták alapján), teljesítményhangolás, SEO, jogi oldalak, tartalomfeltöltés
6. **ÉLESÍTÉS (MVP)**: hu + en (+ de, ha a fordítás kész), indexelés bekapcsolása
7. Élesítés után: blog, programok/kalauz, `publikalas` MCP-eszköz, `de`/`pl` bővítés

---

## Első feladat – add ki promptként

> Ez egy Laravel 13 + Filament 5 projekt (lásd CLAUDE.md). Készítsd el az alapokat a CLAUDE.md döntései szerint, hu és en nyelvvel:
>
> 1. `config/site.php`: `locales` (hu alap, en), `sections`, `reserved_slugs`, `indexable` (env `SITE_INDEXABLE`, alapból false), `admin_emails` (env `ADMIN_EMAILS`, vesszővel). `config/app.php` timezone `Europe/Budapest`.
> 2. `users.role` (admin/editor) és `users.mcp_can_publish`; a User implementálja a `FilamentUser`-t, `canAccessPanel` csak az `admin_emails` címeit engedje.
> 3. Migrációk: `pages` (title, body, meta_description json; hero_image_id nullable; is_home; status enum; draft json nullable; published_at), `url_slugs`, `revisions`.
> 4. Actions: `SaveDraft`, `PublishContent`, `ArchiveContent`, `RestoreRevision` – nyelvenkénti teljesség-ellenőrzés, magyar kötelező, HTML-tisztítás, foglalt slugok, slugváltáskor régi slug megtartása.
> 5. Filament `PageResource`: Magyar / English fülek a munkapéldányon (title, slug – címből automatikusan, body RichEditor kép nélkül, meta_description), `is_home`, „Mentés” és „Publikálás” gomb, verziólista visszaállítással. Táblázat: magyar cím, állapot, van-e publikálatlan változás, módosítva.
> 6. Útvonalak `url_slugs`-ból: `/`, `/en`, `/{slug}`, `/en/{slug}`; locale-middleware; 404 nem publikált vagy hiányos nyelvnél; 301 régi slugra.
> 7. Blade layout mobile-first Tailwinddel: html lang, title, meta description, noindex ha kell, hreflang (csak létező fordítások + x-default → hu), nyelvváltó a CLAUDE.md szabálya szerint, olvasható tipográfia. JavaScript nem kell.
> 8. Statikus HTML: `BuildStaticPages` action, `site:build` parancs, `public/.htaccess` szabály a `public/static/` kiszolgálására; publikáláskor az oldal azonnal újragenerálódik. `public/robots.txt`: `Disallow: /`. `QUEUE_CONNECTION=database`.
> 9. Seeder: admin felhasználó, publikált főoldal HU („Üdvözlünk a Balatonnál”) és EN („Welcome to Lake Balaton”).
> 10. Pest tesztek a CLAUDE.md „Kötelezően tesztelendő” listájából, ami ebben a lépésben releváns.
> 11. Futtasd a teszteket, a Pintet és az `npm run build`-et, és foglald össze, mit csináltál.
>
> Éles szerverre ne telepíts semmit, és ne commitolj .env fájlt.

Előfeltétel: PHP 8.4 `intl`-lel, friss Composer, `gh` CLI. Mivel a mappa nem üres (benne van a CLAUDE.md), a Laravelt ideiglenes mappába telepítsd és másold át: `composer create-project laravel/laravel _app "^13.0"`, tartalmát a gyökérbe, majd `composer require filament/filament:"^5.0" -W`, `php artisan filament:install --panels` (panel ID: `admin`), `composer require laravel/boost --dev` (a `boost:install` a CLAUDE.md-t **ne írja felül**, csak hozzáfűzhet).

**Következő munkamenet:** szállások + szezonális árak, média, ajánlatkérés (3. lépés).

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
