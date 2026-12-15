# CLAUDE.md – mybalatonholiday.com

> Claude Code minden indításkor beolvassa.
>
> Domain: `mybalatonholiday.com` (a cPanel-tárhely fő domainje; a GitHub-repó neve: `balatoninyaralas`).
> Döntések utoljára frissítve: 2026-12-06 – **irányváltás: a fő cél a Claude-dal készített landingekre épülő keresztértékesítési platform; első kör: a Pelso Camping saját szállásai nyaralástervezővel / programajánlóval, a `mybalatonholiday.com`-on.** A „megerősítésre vár” jelölésű pontok javaslatok, amíg a tulajdonos jóvá nem hagyja őket (lásd „Nyitott kérdések”).

## A projekt

**Keresztértékesítési platform Balaton-környéki ajánlatokhoz.** A cég tulajdonosa természetes nyelven leírja Claude-nak, milyen kampányoldalt (landinget) szeretne; Claude a saját skilljei és a platform szabályai alapján megtervezi, munkapéldányként feltölti, majd – ha a tulajdonos jóváhagyja – publikálja. A landing szövegblokkokból, feleletválasztós kártyákból, kvízből, lead-űrlapból, ajánlatdobozból és hasonló **előre gyártott, biztonságos blokkokból** áll. A kitöltés adatbázisba kerül, a látogató a megadott e-mail-címére személyre szabott ajánlatot kap (online ajánlatoldal, opcionálisan PDF-ben), az értékesítés pedig értesítést.

**Első kör (döntés: 2026-12-06):** a **Pelso Camping (Alsóörs) saját szállásait** értékesítjük – mobilházak, parcellák, sátorhelyek – úgy, hogy a vendégnek **ingyenes, személyre szabott nyaralástervet vagy programajánlót** adunk (kvíz → napról napra terv a környék programjaival, esős napi B-tervvel → hozzá illő szállás és azonnali ajánlat). Minden landing a `mybalatonholiday.com` alatt fut, Pelso Camping arculattal és a Pelso Camping üzemeltetőjével mint adatkezelővel. A platform **leváltja a pelsocamping.hu Pelso Landing connectorát** (a meglévő ottani landingek átköltöztetése: lásd „Nyitott kérdések”). Partnerek ajánlatai és más márkák később jöhetnek – az adatmodell már márka-/adatkezelő-mezővel készül, hogy ne kelljen átépíteni.

Folyamat: **tulajdonos leírja → Claude megtervezi (skill + `szabalyok`) → munkapéldány + előnézeti link → jóváhagyás → publikálás → leadek és ajánlatok → kampány-összesítő.**

Egy Laravel-alkalmazás, három bejárat, egy MySQL-adatbázis és médiatár:

- `/` – látogatói oldal: landingek és általános oldalak, **előre generált statikus HTML**-ként (lásd „Statikus HTML”); a kitöltés egyetlen POST-végponton megy a Laravelhez
- `/admin` – Filament admin (landingek, leadek, katalógus, beállítások; szerepkörök: adminisztrátor, szerkesztő)
- `/mcp` – Claude-nak szóló MCP szerver, OAuth-hitelesítéssel – **a platform fő (a tulajdonosnak egyetlen) szerkesztőfelülete**

Célok sorrendben: **csak prompttal, technikai tudás nélkül használható > Claude-ból biztonságosan publikálható landing > a lead és az ajánlat megbízhatóan célba ér (GDPR-tisztán) > gyors mobilon > tiszta többnyelvűség > egyszerűen karbantartható.**

### Alapelv: a felhasználó nem informatikus, csak promptol

A tulajdonos (és később a munkatársai) **nem nyúl HTML-hez, CSS-hez, JavaScripthez, PHP-hoz, beállítófájlhoz vagy szerverhez**, és nem is kell értenie hozzájuk. Minden üzleti művelet elvégezhető egy claude.ai-beszélgetésben, magyarul. Ebből következik:

- **Minden, ami tartalom vagy üzleti beállítás, MCP-eszközzel is elérhető**: landing létrehozása, szövegcsere, fordítás, képcsere, arculat, kvízkérdések, ajánlatszabályok, katalógustételek és árak, lead-címzettek, köszönő- és ajánlatlevél szövege, publikálás, archiválás, **visszaállítás korábbi változatra**, kampány-összesítő. Ha valamit csak az adminban vagy kódban lehet megcsinálni, az hiányosság.
- **Az admin opcionális**: kattintással áttekinthető felület (leadek listája, státuszállítás, képfeltöltés húzással, előnézet), de semmilyen folyamat nem függhet tőle. Szerkesztőmezőben sincs nyers HTML (csak a blokkok űrlapjai).
- **A hibák emberi nyelven jönnek vissza**: minden validációs hiba magyar, üzleti nyelvű, mezőpontos és javítható („A 3. kvízkérdésnek legalább 2 válaszlehetőség kell”), gépi kóddal együtt, hogy Claude maga javítsa és újramentse – a felhasználónak ne kelljen hibát értelmeznie.
- **Minden lépés visszafordítható és látható**: mentés mindig munkapéldányba, minden mentés után előnézeti link, publikálás csak kifejezett „mehet/publikáld” után, minden változat visszaállítható egy mondattal („állítsd vissza a tegnapi verziót”). MCP-n nincs végleges törlés.
- **Jó alapértékek mindenhol**: egy landinghez elég a cél, a célcsoport és az ajánlat; a többit (arculat, sorrend, hozzájárulás-szövegek, levélkeret, noindex, megőrzés) a platform és a skill kitölti. Kötelező technikai döntés a felhasználónál nincs.
- **Amit a blokkok nem tudnak, abból fejlesztési kérés lesz, nem kerülőút**: Claude ilyenkor nem próbál HTML-lel megoldani semmit, hanem a `fejlesztesi_keres` eszközzel rögzíti az igényt (mit szeretne a tulajdonos, melyik landinghez), a fejlesztő e-mailt kap, és a kérés az adminban követhető. Új blokk vagy widget csak kódban, PR-rel, tesztelve kerül be – utána a `szabalyok` automatikusan kínálja.
- **Egyszeri technikai beállítás** (domain, SMTP, DNS, sütikezelő, mérőkódok azonosítói, felhasználók felvétele) a fejlesztő dolga; ezek a tulajdonos elől rejtve maradnak.
- A skill és a `szabalyok` szövegei a felhasználó nyelvén szólnak (landing, kérdés, ajánlat, levél), nem fejlesztői nyelven; Claude a válaszaiban sem használ technikai zsargont (JSON, slug, deploy), hanem azt mondja meg, mi látszik az oldalon.

## Stack

| Réteg | Választás |
| --- | --- |
| Backend | Laravel 13, PHP 8.4 (min. 8.3, `intl` kiterjesztéssel) |
| Adatbázis | MySQL / MariaDB 10.3+ élesen, SQLite helyben; a CI MySQL-en és MariaDB-n is futtat |
| Admin | Filament 5 |
| Frontend | Blade + Tailwind CSS (Vite). Látogatói JS: **egy kis, saját vanilla JS modul** (`resources/js/landing.js`) csak az interaktív blokkokat tartalmazó landingeken. Az adminban a Filament (Livewire) |
| Claude-integráció | `laravel/mcp` + `laravel/passport` (OAuth a claude.ai connectorhoz) + a repóban verziózott Claude-skill (`docs/claude-skill/`) |
| Média | `spatie/laravel-medialibrary` + `filament/spatie-laravel-media-library-plugin` |
| E-mail | SMTP (cPanel-postafiók), sorban küldve; SPF/DKIM/DMARC a domainen |
| PDF | `barryvdh/laravel-dompdf` – tiszta PHP, megosztott tárhelyen is fut (nincs Node/Chrome) |
| Sor / ütemező | `database` queue driver, cronból futtatott `schedule:run` |
| Tesztek | Pest |
| Fejlesztői eszköz | `laravel/boost` (csak `--dev`; verzióhelyes dokumentáció Claude Code-nak) |
| CI/CD | GitHub Actions → tar-csomag SSH-n a tarhely.eu-ra (megosztott tárhely, cPanel; a szerveren nincs rsync) |

Jóváhagyott függőségek indoklása: Passport – a claude.ai egyéni connectorai OAuth-ot várnak, a `laravel/mcp` erre épít; medialibrary – képkonverziók (WebP/AVIF, méretek) és Filament-integráció saját kód helyett. Javasolt: dompdf – PDF-ajánlat megosztott tárhelyen, külső szolgáltatás nélkül.

Tiltott: jQuery, nehéz JS-keretrendszer (React/Vue/Livewire a látogatói oldalon), Node.js a szerveren, harmadik féltől betöltött betűtípus vagy szkript hozzájárulás nélkül (pl. Google Fonts), felesleges Composer/npm csomag. Új függőség csak indoklással, a PR leírásában.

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
- Landing-blokkok: `app/Landing/Blocks/<Típus>Block.php` (séma + validáció + teljesség-ellenőrzés nyelvenként) és `resources/views/landing/blocks/<típus>.blade.php`. Új blokktípus = egy osztály + egy nézet + teszt; a `szabalyok` MCP-eszköz a blokkosztályokból generálja a sémát, így a kettő nem csúszhat el.
- Blade: `resources/views/layouts/`, `resources/views/pages/`, `resources/views/landing/`, `resources/views/components/`.
- Domain-logika `app/Actions/` osztályokban (`SaveDraft`, `PublishContent`, `ArchiveContent`, `RestoreRevision`, `BuildStaticPages`, `StoreSubmission`, `SendOffer` …), hogy az admin és az MCP **ugyanazt** hívja. Filament és MCP-eszköz közvetlenül nem ír a modellbe.

### Többnyelvűség

- Nyelvek: `hu` (alap, előtag nélkül), `en`, `de`; később `pl`. A lista a `config/site.php`-ban él, sehol máshol nincs beégetve.
- Fordítható mezők JSON-ban, nyelvkulccsal (`title->hu`); a landing-blokkok szövegei blokkonként `text.{nyelv}.{mező}` alakban (a Pelso Landing sémájával egyezően).
- **Nincs nyelvi visszaesés**: ha egy tartalom adott nyelven nincs teljesen kitöltve (minden blokk minden kötelező mezője), azon a nyelven 404. Félig magyar német landing nem létezhet. *(Eltérés a Pelso Landingtől, ahol a hiányzó fordítás helyén magyar szöveg jelenik meg.)*
- **A magyar nyelv kötelező**: magyar változat nélkül tartalom nem publikálható.
- A felületi szövegek (gombok, hibaüzenetek, hozzájárulás-szövegek) `lang/<nyelv>.json` fájlokban.
- Időzóna: `Europe/Budapest`.

#### URL-ek és slugok

- Szekció-előtagok nyelvenként a `config/site.php` → `sections` alatt:

  | Szekció | hu | en | de |
  | --- | --- | --- | --- |
  | Landingek / ajánlatok | `ajanlat` | `offer` | `angebot` |
  | Személyre szabott ajánlat (tokenes) | `ajanlatod` | `your-offer` | `ihr-angebot` |
  | Szállások *(ha lesz külön oldaluk)* | `szallasok` | `accommodation` | `unterkuenfte` |

  Példa: `/ajanlat/nyaralastervezo`, `/en/offer/holiday-planner`. Az általános oldalak a gyökérben: `/{slug}`, `/en/{slug}`.
- A slugokat a `url_slugs` tábla tárolja: `locale`, `path` (előtag nélküli teljes út), `sluggable` (morph), `is_current`, egyedi index `(locale, path)`. Az útvonal-feloldás ebből a táblából dolgozik.
- Slug a címből készül (`Str::slug($cim, '-', $nyelv)`), a szerkesztő vagy Claude felülírhatja. A `url_slugs` sor **publikáláskor** jön létre.
- **Slugváltáskor** a régi sor megmarad `is_current = false`-szal, és **301**-gyel átirányít az aktuálisra – a hirdetésekben kint lévő linkek nem törnek el.
- Foglalt slugok: a nyelvkódok, a szekció-előtagok, `admin`, `mcp`, `oauth`, `storage`, `build`, `static`, `livewire`, `filament`, `up`, `kuldes`, `sitemap.xml`, `robots.txt`. Validáció az Actionben.

#### Nyelvváltó és hreflang

- A nyelvváltó **mindig minden aktív nyelvet mutat**: ha a tartalom publikált az adott nyelven, a fordítására visz, ha nem, akkor az adott nyelv főoldalára. Az aktuális nyelv `aria-current`. Landingen a nyelvváltó elrejthető (`settings.language_switcher`).
- `hreflang` alternate link **csak a ténylegesen publikált fordításokra**; `x-default` → a magyar változat. `<html lang>` minden oldalon. Nincs IP- vagy böngészőnyelv-alapú átirányítás.

### Landingek (fő modul)

- **Strukturált, nem nyers HTML.** Claude JSON-t ad (`schema` verzió, `slug`, `title`, `languages`, `theme`, `seo`, `settings`, `blocks[]`), a platform validálja és a saját Blade-blokkjaival rendereli. Nyers HTML, `<script>`, `style`, `on…=` attribútum, iframe, külső kép- vagy betű-URL **nem** fogadható el. Indok: a landing ugyanazon a domainen fut, mint az admin (egy beinjektált szkript az admin munkamenetét is elérné), a leadek személyes adatok, és csak így garantálható a sebesség, az akadálymentesség és a többnyelvűség.
- **Kivétel: saját HTML-es landing, lezárt keretben (döntés: 2026-12-07).** Egyedi, interaktív oldalhoz (pl. a tulajdonos nyaralástervező-prototípusa) Claude teljes HTML-t ad (`html.{nyelv}`, `blocks` üres). A HTML változatlanul fut, de a `/keret/…` útvonalról, `sandbox` iframe-ben (`allow-same-origin` nélkül) és CSP-vel (`connect-src 'none'`, `form-action 'none'`, külső forrás nincs, `sandbox` direktíva). Így nem éri el az admint, a sütiket és a leadeket. Adatot csak `window.mbh.submit()`-tel ad át: postMessage a befoglaló oldalnak, amelyet a platform `html-landing.js`-e ellenőriz és küld a `/kuldes`-re. A válaszok szabad szerkezetűek, méretkorláttal; az eredményt (szegmens, pont, terv) az oldal számolja. A köszönőlevél szövege: `email.{nyelv}`. Kisebb javítás: `html_modositas`. Ára: a sebességért, a mobilnézetért és a fordításért itt Claude és az előnézet felel, nem a séma. Részletek: `app/Landing/HtmlLanding.php`, `szabalyok` → `html`.
- A Pelso Landing (`pelsocamping.hu`) bevált sémájából indulunk (`hero`, `benefits`, `text`, `offer`, `gallery`, `faq`, `signup`, `cta_booking`), kibővítve:

  | Blokk | Tartalom |
  | --- | --- |
  | `hero` | cím, alcím, gomb (cél: `quiz` / `form` / külső foglalási URL az engedélylistáról), kép; opcionálisan a kvíz első kérdése a heróban |
  | `text`, `benefits`, `faq`, `gallery`, `facts` | szöveg, előnykártyák ikonnal, GYIK, galéria, rövid tényfelsorolás |
  | `audience` | „Nektek szól, ha… / Nem nektek szól, ha…” két lista |
  | `choice_cards` | feleletválasztós kártyák (egy vagy több választás, max. N), önállóan vagy kvízlépésként |
  | `quiz` | lépések (`question`, `help`, `options[]{key, label, sub}`, `multi`), folyamatjelző; a válaszokat a `form` küldi el |
  | `form` | lead-űrlap: mezők engedélylistából (keresztnév, e-mail, telefon, létszám, dátum, megjegyzés…), kötelező adatkezelési hozzájárulás, külön marketing-hozzájárulás, visszahívás-kérés; előnézet a várható eredményről |
  | `result` | az eredmény/ajánlat megjelenítése a kitöltés után (a szabálymotor kimenete) |
  | `offer` | ajánlatdoboz: címke, tételek, érvényesség, gombok (foglalás, visszahívás) |
  | `cta` | záró felhívás |
  | `widget` | fejlesztő által megírt, kódban felvett interaktív modul (pl. `nyaralastervezo`), amelyet Claude csak **konfigurál** (adatok, szövegek), kódot nem ír bele |

- **Szabálymotor** (`settings.rules`): a válaszokból szegmens (`segment`), pontszám (`score`) és eredmény (`result_key` → ajánlatváltozat, ajánlott katalógustétel) számolódik. Deklaratív szabályok (`ha válasz X ∈ {…} és Y = … → eredmény / +pont`), **a szerveren kiértékelve** – a böngésző csak megjeleníti, nem dönt. Ugyanaz a kód számol a JS-előnézetben és a szerveren (a JSON-szabályok közösek).
- **Arculat**: `theme.preset` (néhány előre hangolt, mobilon és sötét módban is ellenőrzött paletta) + `theme.accent` (#RRGGBB, csak ha a kontraszt ≥ 4,5:1) + `theme.brand` (logó a médiatárból, márkanév). Betűtípus csak a saját tárhelyes készletből (max. 2 család). Szabad CSS nincs.
- **Előnézet**: minden mentés után aláírt, lejáró előnézeti URL (`/elonezet/{token}`, noindex, a kitöltés tesztmódban fut – nem küld e-mailt, `is_test` jelölést kap).
- Landing-beállítások (`settings`): lead-címzett(ek), ajánlat-sablon, márka/adatkezelő, `noindex` (kampányoldalnál alapból `true`), érvényesség (`valid_from`/`valid_until`, lejárat után „lejárt” oldal 404 helyett), analitika be/ki.
- Állapot és verziók: mint minden tartalomnál (munkapéldány, publikálás egyben, `revisions`, MCP-n nincs törlés).

### Leadek és ajánlat

- `landing_submissions`: `landing_id`, `landing_revision_id` (melyik változat volt élő), `locale`, `answers` (JSON, a kvízkulcsokkal), kapcsolattartási adatok (`name`, `email`, `phone` – titkosított cast), `consents` (adatkezelés időpontja + a szöveg verziója; marketing külön), `callback_requested`, `utm` (source/medium/campaign/content), `segment`, `score`, `result_key`, `status` (`new`, `callback`, `offer_sent`, `won`, `lost`), `offer_token`, `offer_sent_at`, `is_test`, `created_at`. Nincs IP-cím tárolás (a rate limit memóriában/cache-ben számol).
- Beküldés: `POST /kuldes/{landing}` JSON-nal a statikus oldalról. Honeypot + rate limit + `Origin`-ellenőrzés (a CSRF-token statikus oldalon nem használható, ez az útvonal kivétel a CSRF alól). A válaszokat a szerver a landing **aktuális élő** kvízdefiníciója szerint validálja (ismeretlen kulcs → elutasítás).
- Utána sorban: köszönő/ajánló e-mail a látogatónak, értesítő e-mail a lead-címzettnek (a lead adatai az adminban, az e-mailben csak link + összefoglaló).
- **Hírlevél (MailerLite, 2026-12-13)**: a marketinges levelek a MailerLite-ból mennek. Csak az élő marketing-hozzájárulást adó, nem teszt lead kerül át, sorban (`SubscribeToNewsletter`), minimális adattal (e-mail, név, nyelv, landing neve, hozzájárulás ideje); a kimaradtat a `newsletter:sync` pótolja 15 percenként. A leiratkozás mindkét irányban átmegy (`WithdrawMarketingConsent`, illetve aláírt webhook: `/mailerlite/webhook/{márka}`); leiratkozottat csak későbbi, új hozzájárulás iratkoztathat vissza. Minden landing saját MailerLite-csoportot kap (`landings.newsletter_group_id`). Szóban kért megkeresésnél az adminban kijelölt leadek küldhetők át (`RecordVerbalMarketingConsent`: mikor, hogyan, ki rögzítette); ez személyes adat miatt szándékosan nem MCP-eszköz. Márkánként külön fiók a `config/site.php`-ban, egyszeri beállítás: `mailerlite:setup` (`docs/telepites.md` 8.). Állapot promptból: `kampany_osszesito` → `hirlevel_lista`.
- **Programterv PDF-ben (döntés: 2026-12-13)**: a marketinghez hozzájárulóknak a MailerLite automatizmusa küldi a levelet, a PDF titkos linkjével (`settings.plan_newsletter`, `HandOverPlanLink`: a `programterv_link` mező frissülése indítja; `/programterv/{token}`); a többieknek, illetve ha az átadás nem sikerül, a saját levelünk megy csatolt PDF-fel. A megrendelő kérése: minél kevesebb egyedi kód, a leveleket a MailerLite-ban kezeljék, ezért nincs külön tervoldal. Landingenként időzíthető (`settings.plan_pdf`, `plan_pdf_delay` percben, `plan_pdf_time` napszak), leadenként az adminban átütemezhető. `plan_send_at` → `plan:send` percenként → `SendPlan` → `PlanReady` levél; a PDF (`PlanDocument`, `resources/views/pdf/plan.blade.php`, dompdf) a beküldött `plan` sorokból készül, a programok adatait név szerint a katalógusból veszi. Ár nincs benne. Egy napon belüli ismételt küldés azonos válaszokkal a meglévő leadet egészíti ki.
- **Ajánlat**: a `result_key`-hez tartozó ajánlatváltozat (szövegek + katalógustételek + feltételek) → **személyre szabott online ajánlatoldal** (`/ajanlatod/{token}`, noindex, nem statikus, nem kitalálható token, lejár) – ez az elsődleges, mert mobilon olvasható és mérhető. **PDF** *(megerősítésre vár)*: ugyanebből a nézetből dompdf-fel, az e-mail mellékleteként.
- **Katalógus** (`catalog_items`): amit ajánlunk vagy értékesítünk. Első körben két típus:
  - **szállástípus** (Pelso Camping: Beachview, Beach, Premium, Deluxe, Optimum, Venezia, 3 Bedroom mobilház; parcellatípusok; sátorhely): név, leírás, férőhely, alapterület, terasz, elhelyezkedés, képek, „kinek ajánljuk” címkék, árinformáció/kedvezmények szövegesen, foglalási URL (`pelsocamping.hu/booking_new/?lang=…`);
  - **program** (a nyaralástervező és a programajánló alapja): név, helyszín, távolság a kempingtől (km), idősávok (délelőtt/délután/este), címkék (kisgyerek, iskolás, kamasz, pár, nagycsalád, baráti társaság; pihenés, gyerekprogram, aktív, kultúra, gasztro, kényelem), fedett-e (esős napra), kutyával látogatható-e, szezon (egész évben / medenceszezon / főszezon / dátumsáv), leírás, ismételhető-e, forrás és **utolsó ellenőrzés dátuma** (nyitvatartás, menetrend évente változik).
  Később: partnerszállás, csomag, szolgáltatás. A tételek promptból tölthetők és frissíthetők (`katalogus_mentes`); Claude által gyűjtött programadat **ellenőrizetlen** jelölést kap, amíg a tulajdonos jóvá nem hagyja.
- Megőrzés: a lead 12 hónap után automatikusan törlődik (naponta, ütemezve); a marketing-hozzájárulás visszavonható (leiratkozó link minden levélben). Export (CSV) csak adminisztrátornak.
- **MCP-n keresztül alapból személyes adat nem jön ki**: Claude csak összesítést lát (kitöltések száma, konverzió, szegmensek, válaszeloszlás), egyes leadet nem. **Kivétel (döntés: 2026-12-15): `leadek_lista`** – egy landing kitöltői névvel, e-maillel, telefonnal és olvasható válaszokkal (a főnök bemásolja a landing címét → Claude Excelt és elemzést, grafikont készít). Csak adminisztrátornak, külön joggal (`users.mcp_can_read_leads`, bekapcsolás: `php artisan user:mcp-leads <email>`); minden lekérés naplózva, a lekért leadek számával (`mcp_logs`). Az adat a claude.ai-ba kerül: az Anthropic adatfeldolgozóként szerepeljen az adatkezelési tájékoztatóban.

### Statikus HTML

- A publikált landingek és oldalak **fájlba generálódnak**: `public/static/<nyelv-előtag>/<út>/index.html`. A `public/.htaccess` először ezt szolgálja ki, ha létezik; ha nem, a kérés a Laravelhez megy (404, 301, előnézet, ajánlatoldal, beküldés).
- Publikáláskor az érintett tartalom oldalai **azonnal** (szinkron) újragenerálódnak; listák, menü, `sitemap.xml` **sorban** (cron, ≤ 1 perc).
- Telepítéskor az Actions `php artisan site:build`-et futtat.
- Statikus oldalon nincs session, CSRF-token, személyre szabott tartalom. A kvíz állapota a böngészőben él (opcionálisan `sessionStorage`), személyes adat csak a beküldéskor hagyja el.

### Sebesség és mobil

Célok mobilon: LCP < 2,0 s, INP < 200 ms, CLS < 0,05, első betöltés < 500 KB, PageSpeed mobil 90+.

- Mobile-first: minden blokk először 375 px-re készül; nincs vízszintes görgetés; világos és sötét mód.
- Képek: `srcset`, AVIF/WebP, `loading="lazy"` (a hero kivétel, az előtöltve), mindig `width`/`height`.
- Betűtípus saját tárhelyről, max. 2 család, `font-display: swap`.
- CSS < 30 KB; `landing.js` < 15 KB (gzip), csak interaktív blokk esetén töltődik be.
- Harmadik fél szkriptje (GA4, Meta Pixel, chat) csak hozzájárulás után töltődik; az eseményeket (`quiz_started`, `quiz_completed`, `lead`, `offer_click`, `callback_request`) a `landing.js` a `dataLayer`-be teszi.
- Érintési célterület ≥ 44 px, alapbetű 16 px, WCAG AA kontraszt, billentyűzettel bejárható kvíz, `aria-live` a lépésváltásnál, `prefers-reduced-motion`.

### Indexelés

- `config/site.php` → `indexable` (env `SITE_INDEXABLE`, alapból `false`) – globális kapcsoló. Amíg `false`: minden oldal `noindex, nofollow`, `robots.txt`: `Disallow: /`.
- Ha `true`: landingenként a `noindex` beállítás dönt (kampányoldal alapból noindex); a `robots.txt` dinamikus, a `sitemap.xml` csak indexelhető oldalakat tartalmaz.
- Jelszóvédelem opcionális (GitHub secret: `BASIC_AUTH_USER` + `BASIC_AUTH_PASSWORD`); a `/mcp`, `/oauth` és `/kuldes` utak kivételt kapnak alóla.

### Felhasználók és jogosultság

- Belépés: csak az `ADMIN_EMAILS` (env) listában szereplő e-mail léphet be (`FilamentUser::canAccessPanel`) – ez a kemény kapu.
- Szerepkör: `users.role` enum (`admin`, `editor`), külső csomag nélkül.
  - `editor`: landingeket és oldalakat szerkeszt, **publikál**, archivál, médiát kezel, leadeket lát és státuszt állít.
  - `admin`: ugyanez + felhasználók, beállítások, katalógus, törlés, lead-export, MCP-publikálási jog kiosztása.
- `users.mcp_can_publish` (bool): az adott felhasználó nevében kapcsolódó Claude használhatja-e a `publikalas` eszközt. *(Javaslat: a tulajdonosnál `true` – ő a jóváhagyó, a chatben mondott „mehet” a jóváhagyás.)*

### MCP végpont (`/mcp`)

- Hitelesítés: **OAuth 2.1** (Passport, a `laravel/mcp` OAuth-útvonalaival). A connector hozzáadásakor a felhasználó a saját admin-fiókjával jelentkezik be; a token az ő nevében dolgozik. Helyi teszthez Passport personal access token.
- A pontos `laravel/mcp`/Passport API-t implementáláskor a Boost dokumentációkeresőjével ellenőrizd, ne emlékezetből.

Eszközök (magyar nevek, a Pelso Landing connector mintájára):

| Eszköz | Feladat |
| --- | --- |
| `szabalyok` | A teljes landing-séma (blokkok, mezők, hosszkorlátok, szabálymotor, paletták, betűk, katalógustípusok), a hangnem és a tiltások – **a blokkosztályokból generálva**; Claude mentés előtt mindig olvassa |
| `tartalom_lista` | Landingek és oldalak listája típussal, nyelvekkel, állapottal, élő URL-lel |
| `tartalom_lekeres` | Egy tartalom minden nyelven (élő + munkapéldány) |
| `tartalom_mentes` | Létrehozás/módosítás, **mindig a munkapéldányba**; validációs hibáknál mezőpontos, javítható hibalista; válaszban az előnézeti URL |
| `forditas_mentes` | Egy nyelv mentése meglévő tartalom munkapéldányába |
| `kep_feltoltes`, `kepek_listaja` | Médiatár, nyelvenkénti alt szöveggel; feltöltés a chatbe csatolt képből vagy nyilvános URL-ből (ha a claude.ai a csatolmányt nem tudja átadni, Claude az admin húzd-és-ejtsd feltöltőjére irányít, és a kép ott azonnal kiválasztható) |
| `katalogus_lista`, `katalogus_mentes` | A keresztértékesíthető tételek (típus, név, leírás, kép, ár, érvényesség) – a szabályok ezekre hivatkoznak; módosítás munkapéldányba, mint a landingeknél |
| `verziok_lista`, `visszaallitas` | Egy tartalom korábbi változatai emberi leírással („tegnap 14:20, Claude: kvízkérdés átírva”); bármelyik visszatölthető a munkapéldányba |
| `archivalas` | Landing levétele az oldalról (visszahozható) – törlés nincs |
| `publikalas` | Csak ha a felhasználónál `mcp_can_publish = true`; a válaszban az élő link |
| `kampany_osszesito` | Landingenként: megtekintés (ha van mérés), kitöltés, konverzió, szegmens- és válaszeloszlás, státuszok – **személyes adat nélkül** (a landing a bemásolt címével is megadható) |
| `leadek_lista` | Egy landing kitöltői (név, e-mail, telefon, válaszok, állapot, forrás) táblázathoz és elemzéshez – **csak adminisztrátornak, külön joggal** (`mcp_can_read_leads`) |
| `fejlesztesi_keres` | Amit a meglévő blokkok nem tudnak: az igény rögzítése a fejlesztőnek (e-mail + admin-lista), a felhasználó visszajelzést kap a státuszáról |

Szabályok: minden hívás naplózva (`mcp_logs`: felhasználó, eszköz, paraméterek összefoglalója, eredmény, idő); MCP-n keresztül nincs törlés, csak archiválás; minden módosítás verzióként visszavonható.

**Claude-skill** (`docs/claude-skill/landing-keszito/SKILL.md`, a repóban verziózva, a tulajdonos claude.ai-fiókjába telepítve – a telepítést a fejlesztő végzi): hogyan kérdezzen vissza üzleti nyelven (cél, célcsoport, ajánlat, határidő, nyelvek – legfeljebb néhány kérdés, a többi alapérték), hogyan építse fel a landinget (fájdalompont → ígéret → kvíz → lead → ajánlat), hangnem, tiltott állítások, ellenőrzőlista publikálás előtt, és hogyan számoljon be emberi nyelven (mi változott, előnézeti link, mi a következő lépés). A skill a sémát nem másolja – a `szabalyok` eszköz az egyetlen forrás.

**Használati útmutató a tulajdonosnak** (`docs/hasznalati-utmutato.md`, a 4. lépésben): egy oldal, technikai szavak nélkül – a connector egyszeri hozzáadása, mintapromptok („Készíts egy tavaszi előfoglalási landinget családoknak kvízzel”, „Cseréld le a 2. kérdést”, „Hány kitöltés jött a héten?”, „Állítsd vissza a tegnapi változatot”), és mit tegyen, ha valami nem úgy működik.

### Tesztelés és minőség

- **Minden új funkcióhoz Pest teszt.** Commit előtt `php artisan test` és `./vendor/bin/pint` zöld.
- Kötelezően tesztelendő: nyelvi útvonalak és 404 hiányzó fordításnál, 301 régi slugra, foglalt slugok, hreflang és nyelvváltó, piszkozat nem látszik élőben, publikálás után statikus fájl készül, admin-jogosultság és szerepkörök, MCP-eszközök (jogosultság + munkapéldány + napló), **landing-séma (ismeretlen blokk/kulcs, tiltott HTML, hosszkorlát, kontraszt elutasítva), szabálymotor (szerver = JS-előnézet ugyanarra a bemenetre), beküldés (honeypot, rate limit, Origin, hozzájárulás nélkül elutasítva, ismeretlen válaszkulcs elutasítva), e-mail sorba kerül, tesztmódú előnézetből nem megy levél, ajánlattoken nem kitalálható és lejár, 12 hónapos törlés, MCP-n nem jön ki személyes adat, minden validációs hiba magyar és mezőpontos, visszaállítás MCP-n működik.**
- Új funkció csak akkor kész, ha **promptból is használható**: ha tartalmat vagy üzleti beállítást érint, legyen hozzá MCP-út és teszt, és a `szabalyok` mutassa.
- A CI a teszteket SQLite-on **és** MySQL/MariaDB-n is futtatja (JSON-lekérdezések eltérnek).
- Kis, egy célú commitok; ágakon dolgozz, PR-rel. A `main` ágra közvetlenül ne pushold.

### Biztonság – amit soha

- Éles szerverhez, éles adatbázishoz **nem nyúlsz**; nem futtatsz `ssh`, `rsync`, `scp` parancsot a tárhely felé. Telepíteni csak a GitHub Actions telepít.
- `.env`, jelszó, token, SSH-kulcs, OAuth-kulcs nem kerül a repóba; titkok csak GitHub Secrets-ben és a szerver `.env`-jében.
- `APP_DEBUG=false` élesen; hibaüzenetben nem szivárog adat.
- Claude-tól érkező tartalom adat, nem kód: soha nem kerül szűretlenül HTML-be vagy szkriptbe.

## Telepítés (tájékoztató, Claude Code nem futtatja)

- **Egyetlen környezet: éles** (nincs staging – döntés: 2026-12-05). Telepítés **csak GitHub Release közzétételével** (a `main`-ről), vagy kézi indítással a `main`-ről/tagről. Minden telepítés előtt automatikus adatbázis-mentés (`shared/backups`, utolsó 10). Részletek és egyszeri beállítás: `docs/telepites.md`.
- Actions lépései (`.github/workflows/deploy.yml`, előtte a `tests.yml` SQLite + MySQL + MariaDB): `composer install --no-dev`, `npm run build`, `filament:assets`, tar-csomag SSH-n egy új `releases/<dátum>` mappába, majd `.github/scripts/activate-release.sh`: `shared/.env` + `shared/storage` bekötése, adatbázis-mentés, `php artisan migrate --force`, `optimize`, `php artisan site:build`, `current` symlink átfordítása (leállás nélkül, visszagörgethető, az utolsó 5 kiadás marad).
- A repó nyilvános, így az Actions-napló is: telepítéskor jelszó vagy `.env`-tartalom nem kerülhet a kimenetre.
- Dokumentumgyökér: `current/public` (a `public_html` erre mutató symlink); `storage/` és `.env` a kiadásokon kívül, közös mappában.
- Cron (cPanel): `* * * * * /opt/cpanel/ea-php84/root/usr/bin/php <út>/current/artisan schedule:run` (a sima `php` a tárhelyen 8.1!). Az ütemező percenként `queue:work --stop-when-empty --max-time=50`-et futtat `withoutOverlapping()`-gal (e-mailek, PDF, képkonverzió, statikus újragenerálás), naponta törli a lejárt leadeket és ajánlattokeneket.
- Mentés: napi adatbázis-mentés (14 nap) és heti külső mentés – **még beállítandó**.

## Ütemterv – a landing-folyamat minél előbb éljen

1. ✅ **Alapok**: Laravel + Filament, oldalak (hu, en), `url_slugs`, munkapéldány + verziók, szerepkörök, statikus HTML-generálás
2. ✅ **CI/CD és éles környezet**: tarhely.eu, tar-feltöltés, mentés telepítés előtt, admin belépés működik (2026-12-06)
3. **Landing MVP (kézzel, az adminból)**: `landings` modell a meglévő munkapéldány/verzió/slug mechanizmusra; blokkosztályok + Blade-blokkok (`hero`, `text`, `benefits`, `audience`, `faq`, `choice_cards`, `quiz`, `form`, `result`, `offer`, `cta`); `landing.js`; arculat-presetek és saját betűk; statikus generálás; `POST /kuldes`; `landing_submissions` + Filament lead-lista státusszal; köszönő + értesítő e-mail (SMTP); hozzájárulás-szövegek; 12 hónapos törlés. Média (medialibrary, `Image`) a hero- és galériaképekhez.
4. **Claude-folyamat**: MCP (OAuth, `szabalyok` a blokkosztályokból, `tartalom_*`, `kep_*`, `verziok_lista`/`visszaallitas`, `archivalas`, `publikalas`, `fejlesztesi_keres`, `mcp_logs`), emberi nyelvű hibaüzenetek, előnézeti URL, a `landing-keszito` skill és a használati útmutató; próba: a mellékelt Pelso-nyaralástervező újraépítése blokkokból, **a tulajdonossal együtt, csak promptokkal** (elfogadási feltétel: közben senkinek nem kell kódhoz vagy adminhoz nyúlnia). **Ettől kezdve a tulajdonos maga készít landingeket → ez a platform MVP-je.**
5. **Nyaralástervező és ajánlat (a Pelso-kör fő terméke)**: katalógus (szállástípusok + programok, promptból feltölthetően), szabálymotor (szegmens, pont, ajánlott szállás), az első két `widget`: **`nyaralastervezo`** (napról napra terv délelőtt/délután/este, esős napi B-terv, programcsere 3 alternatívából, kedvencek) és **`programajanlo`** (szűrhető programlista a válaszok alapján); személyre szabott ajánlatoldal tokennel (a terv + az ajánlott szállás + az aktuális kedvezmények), a terv e-mailben, PDF-melléklet, lead-pontszám, `kampany_osszesito`, CSV-export. Elfogadás: a mellékelt prototípus („Balatoni nyaralástervező”) teljes funkcionalitása blokkokból + widgetekből, promptból összerakva.
6. **Mérés és finomítás**: hozzájárulás-kezelő, GA4/Meta Pixel események, UTM-riport az adminban; további widgetek igény szerint; A/B változatok; a pelsocamping.hu meglévő landingjeinek átköltöztetése és 301-es átirányítása.
7. **Később**: általános oldalak designja, SEO, sitemap, jogi oldalak; `de`/`pl`; blog/programok, ha a keresztértékesítés indokolja; CRM- vagy foglalásirendszer-integráció.

## Nyitott kérdések (a tulajdonos dönt)

Eldöntve (2026-12-06): első körben a Pelso Camping saját szállásai, nyaralástervezővel / programajánlóval; a Pelso Landing connectort ez a platform váltja le; minden landing a `mybalatonholiday.com`-on fut.

1. **Adatkezelő**: a Pelso Camping üzemeltetőjének pontos cégadatai és az adatkezelési tájékoztató helye (a landing láblécébe és a hozzájárulás szövegébe kell). Mivel a landing nem a pelsocamping.hu-n fut, a tájékoztatóban szerepeljen, hogy a `mybalatonholiday.com` az ő megbízásukból kezeli az adatokat (adatfeldolgozói viszony) – jogi ellenőrzés javasolt.
2. **A pelsocamping.hu meglévő landingjei**: átköltöztessük őket (és a régi címeket átirányítsuk ide), vagy hagyjuk lejárni? Mikor kapcsoljuk le a régi connectort?
3. **PDF** feltétlenül kell, vagy elég az e-mail + online ajánlatoldal (javaslat: online oldal elsődlegesen, PDF opcionális melléklet)?
4. **Publikálás**: a tulajdonos Claude-ja közvetlenül publikálhat (`mcp_can_publish`), vagy minden landing az adminban kap emberi jóváhagyást?
5. **A lead útja tovább**: elég az e-mail-értesítés + admin-lista, vagy kell CRM / foglalási rendszer / Google Sheets felé továbbítás?
6. **Programadatok**: ki ellenőrzi a programkatalógust (nyitvatartás, menetrend, árak), és milyen gyakran? Javaslat: Claude összegyűjti, a tulajdonos promptban jóváhagyja, évente egyszer szezon előtt frissítés.
7. **Mérés**: GA4 és/vagy Meta Pixel kell-e az első kampányokhoz (ehhez sütikezelő is kell)?

**Következő munkamenet:** a 3. lépés (landing MVP) – a `landings` adatmodell (márka-/adatkezelő-mezővel) és az első blokkok. A nyitott 1. kérdés (adatkezelő) az első éles landing előtt kell, a fejlesztést nem akasztja meg.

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
