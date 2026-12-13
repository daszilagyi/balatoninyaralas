# Telepítés (tarhely.eu, cPanel) – egyetlen környezet: éles

A telepítést **csak a GitHub Actions** végzi (`.github/workflows/deploy.yml`). Staging nincs: élesítésig az éles oldal rejtett (noindex, `robots.txt: Disallow: /`, és opcionálisan jelszó).

| Esemény | Mi történik |
| --- | --- |
| PR / push a `main`-re | csak tesztek (SQLite, MySQL 8, MariaDB 10.6) – **nincs telepítés** |
| **GitHub Release** közzététele a `main`-ről | tesztek → telepítés élesre |
| Actions → *Telepítés* → *Run workflow* (a `main`-ről) | tesztek → telepítés élesre (első alkalommal „seed” is kérhető) |

Minden telepítés **előtt** automatikus adatbázis-mentés készül (`shared/backups/`, az utolsó 10 marad). Ha a mentés nem sikerül, nincs migráció és nincs átállás.

## Mappaszerkezet a szerveren

`DEPLOY_PATH` például `/home/<cpanel-felhasználó>/balatoninyaralas` (a `public_html`-en **kívül**):

```
DEPLOY_PATH/
├── releases/20261205-101500-abc1234/   ← kiadások (az utolsó 5 marad)
├── shared/
│   ├── .env                            ← kézzel, egyszer (lásd 4. lépés)
│   ├── .htpasswd                       ← jelszavas védelem (a telepítő írja, ha be van kapcsolva)
│   ├── backups/                        ← adatbázis-mentések
│   └── storage/                        ← feltöltések, naplók, cache
└── current -> releases/…               ← az aktív kiadás
```

A **dokumentumgyökér: `DEPLOY_PATH/current/public`**.

---

## 1. SSH-kulcs importálása a cPanelben

A GitHub Actions ezzel a kulccsal lép be a tárhelyre. A kulcspár a saját gépeden készül; a **privát** fele csak a GitHub Secretsbe kerül, a **publikus** felét importálod a cPanelbe.

### 1/a. Kulcspár (ha még nincs)

Git Bash-ben:

```bash
ssh-keygen -t ed25519 -N "" -C "github-actions-deploy" -f ~/.ssh/balatoninyaralas_deploy
cat ~/.ssh/balatoninyaralas_deploy.pub
```

Az utolsó parancs kiírja a publikus kulcsot – egyetlen sor, így kezdődik: `ssh-ed25519 AAAA…`. Ezt másold ki.

### 1/b. Importálás – tarhely.eu (Jailed SSH, nincs „SSH Access” menü)

1. cPanel → *Biztonság* → **Jailed SSH** → bekapcsolás. (Adatok: IP `185.51.188.77`, port `22`, felhasználó `mybalato`.)
2. cPanel → **File Manager** → *Settings* → **Show Hidden Files (dotfiles)**.
3. `/home/mybalato` → **+ Folder**: `.ssh` → benne **+ File**: `authorized_keys`.
4. Az `authorized_keys`-be (*Edit*) egy sorban a publikus kulcs (`ssh-ed25519 AAAA… github-actions-deploy`) → *Save Changes*.
5. *Change Permissions*: `.ssh` → **700**, `authorized_keys` → **600**.

> Az `authorized_keys` **fájl** legyen, ne mappa (a File Managerben könnyű mappaként létrehozni). Ellenőrzés a terminálban: `ls -la ~/.ssh` – a sor `-rw-------`-tel kezdődjön, ne `d`-vel.

### 1/b. Importálás – általános cPanel („SSH Access” menüvel)

1. Lépj be a cPanelbe (tarhely.eu ügyfélkapu → a tárhely → *cPanel belépés*).
2. Keresd meg: **Biztonság / Security → SSH Access** (keresőbe: „SSH”).
3. Kattints: **Manage SSH Keys**.
4. Kattints: **Import Key**.
5. Töltsd ki:
   - **Choose a name for this key:** `balatoninyaralas_deploy`
   - **Paste the private key:** *üresen hagyod!*
   - **Passphrase:** *üresen hagyod*
   - **Paste the public key:** a kimásolt `ssh-ed25519 AAAA… github-actions-deploy` sor
6. **Import** → majd vissza: **Go Back**.
7. A **Public Keys** listában a `balatoninyaralas_deploy` sorában: **Manage** → **Authorize**.
   Az állapot ezután: *authorized*. **Enélkül a kulcs nem működik.**

### 1/c. A belépési adatok

- **Host:** általában a tárhely szervere (pl. `sXX.tarhely.eu`) – a cPanel jobb oldali *Általános információk / General Information* paneljén („Shared IP Address”, „Server Name”), vagy a tarhely.eu ügyfélkapuban.
- **Port:** a tarhely.eu SSH-portja (ha nem a 22-es, a tarhely.eu súgója / ügyfélszolgálat megmondja).
- **Felhasználó:** a cPanel-felhasználónév (a cPanel jobb oldali paneljén: *Current User*).

Próba a saját gépedről (ha szeretnéd):

```bash
ssh -i ~/.ssh/balatoninyaralas_deploy -p <port> <felhasználó>@<host> "echo ok; which php; ls /opt/cpanel | grep php"
```

Ha `ok` jön vissza, a kulcs rendben van. A kimenetből a PHP 8.4 útvonala is látszik (pl. `/opt/cpanel/ea-php84/root/usr/bin/php`).

> Ha a cPanelben nincs *SSH Access* menü, az SSH nincs bekapcsolva a csomagon: a tarhely.eu ügyfélszolgálatánál kérhető.

---

## 2. Adatbázis

cPanel → **MySQL® Databases**:

1. *Create New Database*: pl. `balaton` → a teljes név `<felhasználó>_balaton` lesz.
2. *Add New User*: pl. `balaton`, erős jelszóval → `<felhasználó>_balaton`.
3. *Add User To Database* → **ALL PRIVILEGES**.

## 3. Domain és dokumentumgyökér

A `mybalatonholiday.com` a tárhely **fő domainje**, a dokumentumgyökere fixen a `public_html`. Ezért az **első sikeres telepítés után** a `public_html` mappát egy symlinkre cseréljük, amely mindig az aktuális kiadásra mutat (a saját gépedről, a telepítő kulccsal):

```bash
ssh -i ~/.ssh/balatoninyaralas_deploy mybalato@185.51.188.77 \
  'cd ~ && mv public_html public_html.regi && ln -s balatoninyaralas/current/public public_html && ls -l public_html'
```

A régi tartalom a `public_html.regi` mappában marad (később törölhető). Visszaállítás: `rm public_html && mv public_html.regi public_html`.

- **PHP-verzió:** cPanel → **MultiPHP Manager** → a domainhez **PHP 8.4 (ea-php84)**. Ez csak a webes PHP-t állítja: a parancssori `php` (`/usr/local/bin/php`) a tarhely.eu-n **8.1** marad, ezért a telepítő (`PHP_BIN`) és a cron **mindig a teljes utat** használja: `/opt/cpanel/ea-php84/root/usr/bin/php`. A bővítmények (`intl`, `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `zip`, `sodium`) az ea-php84-ben megvannak; ha egy hiányzik, a szolgáltató telepíti. Ellenőrzés: `/opt/cpanel/ea-php84/root/usr/bin/php -m`.
- **SSL:** cPanel → **AutoInstall SSL** / *SSL/TLS Certificates* – a symlink után ellenőrizd, hogy a tanúsítvány érvényes.
- Kiegészítő (addon) domainnél nem kell symlink: cPanel → *Domains* → *Document Root*: `balatoninyaralas/current/public`.

## 4. `shared/.env`

cPanel → *File Manager*: hozd létre a `balatoninyaralas/shared/` mappát, benne a `.env` fájlt (a pontos név: `.env`; a rejtett fájlok megjelenítése: *Settings → Show Hidden Files*).

Az `APP_KEY`-t a saját gépeden generáld: `php artisan key:generate --show`.

```dotenv
APP_NAME="My Balaton Holiday"
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://<domain>
APP_LOCALE=hu
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=hu_HU

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<felhasználó>_balaton
DB_USERNAME=<felhasználó>_balaton
DB_PASSWORD='<jelszó>'

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=<smtp>
MAIL_PORT=465
MAIL_USERNAME=<...>
MAIL_PASSWORD='<...>'
MAIL_FROM_ADDRESS=<...>
MAIL_FROM_NAME="${APP_NAME}"

# Élesítésig false! (noindex + robots.txt Disallow)
SITE_INDEXABLE=false
ADMIN_EMAILS=<e-mail1>,<e-mail2>

# Csak az első telepítés seedjéhez, utána töröld:
SEED_ADMIN_PASSWORD='<erős jelszó>'
```

Jelszót egyszeres idézőjelbe tegyél (`'...'`), így a különleges karakterek (`#`, `$`, `"`) sem okoznak gondot.

Mire figyelj:

- Ne a helyi `.env`-et másold: a friss Laravel-`.env`-ben a `DB_HOST` … `DB_PASSWORD` sorok `#`-tel ki vannak kommentezve – így a telepítő mentése „Access denied … using password: NO” hibával áll le.
- Ellenőrzés (csak a kulcsokat és az értékek hosszát írja ki): `grep -nE '^DB_' .env | awk '{i=index($0,"="); print substr($0,1,i-1), length(substr($0,i+1))}'` – hat sor, mind 0-nál hosszabb.
- A `SEED_ADMIN_PASSWORD` nélkül a seed szándékosan leáll (szerveren nem generálunk jelszót, mert a napló nyilvános).
- Élesben a Laravel a **gyorsítótárazott** konfigurációt olvassa: a `.env` későbbi módosítása csak új telepítés vagy `php artisan optimize` (a `current` mappában, teljes PHP-úttal) után lép életbe.

## 5. GitHub Environment és secretek

GitHub → repó → *Settings* → *Environments* → `production`. Ajánlott: *Deployment branches and tags* → **Selected**: `main` és `v*` tagek.

Secretek (a saját gépeden, a `gh` CLI-vel).

> **Git Bash-ben** a `/`-rel kezdődő értékeket (`DEPLOY_PATH`, `PHP_BIN`) a shell Windows-útvonallá alakítja (`C:/Program Files/Git/home/…`), és ez kerülne a secretbe. Ezeket `MSYS_NO_PATHCONV=1 gh secret set …` formában, vagy PowerShellből állítsd be.

```bash
gh secret set SSH_HOST        --env production --body "<host>"
gh secret set SSH_PORT        --env production --body "<port>"
gh secret set SSH_USER        --env production --body "<cpanel-felhasználó>"
gh secret set SSH_PRIVATE_KEY --env production < ~/.ssh/balatoninyaralas_deploy
ssh-keyscan -p <port> <host> 2>/dev/null | gh secret set SSH_KNOWN_HOSTS --env production
MSYS_NO_PATHCONV=1 gh secret set DEPLOY_PATH --env production --body "/home/<cpanel-felhasználó>/balatoninyaralas"
MSYS_NO_PATHCONV=1 gh secret set PHP_BIN     --env production --body "/opt/cpanel/ea-php84/root/usr/bin/php"

# Opcionális – élesítésig jelszót kér az egész oldal:
gh secret set BASIC_AUTH_USER     --env production --body "<név>"
gh secret set BASIC_AUTH_PASSWORD --env production --body "<jelszó>"
```

A jelszavas védelem kikapcsolása: a két `BASIC_AUTH_*` secret törlése (`gh secret delete BASIC_AUTH_USER --env production`, ugyanígy a másik), majd egy új telepítés.

## 6. Cron

cPanel → **Cron Jobs** → *Common Settings*: *Once Per Minute* → parancs:

```
/opt/cpanel/ea-php84/root/usr/bin/php /home/<felhasználó>/balatoninyaralas/current/artisan schedule:run >> /dev/null 2>&1
```

A sima `php` itt a 8.1-es parancssori PHP lenne – mindig a teljes utat add meg.

## 7. Első telepítés

1. A `main`-en legyenek a változások (PR-ek mergelve).
2. GitHub → *Actions* → **Telepítés** → *Run workflow* → branch: `main`, **seed: ✓** → *Run*.
   A naplóban az *Aktiválás* lépésnél: `Admin: … (jelszó: SEED_ADMIN_PASSWORD)` és `Statikus oldalak elkészültek: N fájl` (N > 0). Ha `SEED: 0` látszik, a pipa kimaradt.
3. `public_html` → symlink (3. lépés).
4. Belépés: `https://<domain>/admin` (az `ADMIN_EMAILS` első címe + a `SEED_ADMIN_PASSWORD`).
5. Utána töröld a `SEED_ADMIN_PASSWORD` sort a `shared/.env`-ből, és a `current` mappában futtasd: `/opt/cpanel/ea-php84/root/usr/bin/php artisan optimize`.

## 8. Hírlevél (MailerLite)

Aki a landingen bejelöli a marketing-hozzájárulást, annak a címe átkerül a MailerLite-ba; a marketinges leveleket onnan küldjük. Amíg az API-kulcs és a csoport nincs megadva, a kapcsolat ki van kapcsolva.

1. MailerLite → *Integrations* → **MailerLite API** → új token (csak egyszer látszik). Ha a tokent létrehozó felhasználót törlik, a token megszűnik.
2. A `shared/.env`-be: `BRAND_PELSO_MAILERLITE_API_KEY='<token>'`.
3. A `current` mappában (teljes PHP-úttal):
   ```bash
   PHP=/opt/cpanel/ea-php84/root/usr/bin/php
   $PHP artisan optimize && $PHP artisan mailerlite:setup
   ```
   Ez kipróbálja a kulcsot, és létrehozza a MailerLite-ban a „Weboldal – Pelso Camping” csoportot, a `Nyelv`, `Landing` és `Programterv link` mezőt és a leiratkozás-jelzést (webhook), majd kiír két sort.
4. A kiírt `…GROUP_ID` és `…WEBHOOK_SECRET` sort is a `.env`-be, utána `$PHP artisan optimize`. Az átadás ettől kezdve él; **a korábban hozzájárulást adó, még meglévő leadek is átkerülnek** (15 percenként legfeljebb 50).
5. Ajánlott: MailerLite → *Account settings* → *Subscribe settings* → **Double opt-in for API and integrations**.

Mi megy át: e-mail-cím, név, nyelv, a landing neve és a hozzájárulás időpontja. Telefonszám, üzenet és kvízválasz nem.

- **Kampányonként**: minden landing saját csoportot kap a MailerLite-ban (`Kampány: <cím> (#szám)`), az első átadáskor jön létre. A közös csoportba is mindenki bekerül.
- **Szóban kért megkeresés**: admin → *Leadek* → szűrés landingre → kijelölés → *Hírlevéllistára (MailerLite)*. A hozzájárulás útja, ideje és rögzítője a lead mellett megmarad.
- Hiba esetén a lead adatlapján látszik az ok, és a rendszer 15 percenként újrapróbálja.
- A leiratkozás mindkét irányban átmegy. Aki leiratkozott, csak új hozzájárulással kerül vissza.
- **Törlési kérésnél** (GDPR) a MailerLite-ban is törölni kell a címet (*Forget*); a lead törlése azt nem végzi el. A 12 hónapos lead-törlés a hírlevéllistát nem érinti.
- Bekapcsolás előtt az adatkezelési tájékoztatóban szerepeljen a MailerLite mint adatfeldolgozó.
- Jelszavas védelem (`BASIC_AUTH_*`) mellett a leiratkozás-jelzés nem ér ide.

## 9. Programterv levele a MailerLite-ból

A nyaralástervező kitöltője a tervét PDF-ben kapja meg. Aki hozzájárult a marketinghez, annak a MailerLite küldi a levelet a PDF linkjével; a többieknek a weboldal, csatolt PDF-fel.

1. A szerveren egyszer (létrehozza a `Programterv link` mezőt; a `.env`-hez nem kell nyúlni):
   ```bash
   /opt/cpanel/ea-php84/root/usr/bin/php ~/balatoninyaralas/current/artisan mailerlite:setup
   ```
2. MailerLite → *Automations* → új automatizmus → indító: **Updated field**; mező: `Programterv link`; szabály: **Contains**; érték: `programterv`.
3. Következő lépésnek **Email**, várakozás nélkül (az időzítést a weboldal végzi). Feladó: a cég címe. Javasolt szöveg:
   - Tárgy: `Összeállítottuk a programodat`
   - `Szia {$name}! Elkészült a személyre szabott balatoni programterved. Itt tudod megnyitni és letölteni:`
   - Gomb: „Megnézem a tervemet”, a linkje: `{$programterv_link}`. Alá szövegként is: `{$programterv_link}`.
4. Kapcsold be az automatizmust, **majd** a landingen: admin → *Landingek* → „Programterv küldése PDF-ben” és „A terv levelét a MailerLite küldi” → publikálás.
5. Próba: töltsd ki az élő oldalt saját címmel, marketing-hozzájárulással. Jó, ha megjön a levél, és a gomb megnyitja a PDF-et. Ha a gomb nem működik, maradjon a szöveges link. Utána adminból (*Leadek* → a lead → „Terv kiküldése”) küldd újra: ilyenkor is meg kell jönnie a levélnek.

- A lead adatlapján látszik, hogy a link át lett-e adva a MailerLite-nak, vagy a weboldal küldte a levelet. Azt, hogy a MailerLite ténylegesen kiküldte-e, csak ott lehet látni.
- **Ha az automatizmust kikapcsolják, a landingen is ki kell kapcsolni** „A terv levelét a MailerLite küldi” beállítást, különben a hozzájárulást adó vendégek nem kapják meg a tervüket.
- A link addig él, amíg a lead megvan (legfeljebb 12 hónap). Aki ismeri a linket, megnyithatja: a PDF-ben keresztnév, program és szállásajánlás van, elérhetőség nincs.

## Kiadás (minden további telepítés)

```bash
gh release create v0.1.0 --target main --generate-notes
```

## Visszagörgetés

cPanel → *Terminal*:

```bash
cd ~/balatoninyaralas
ls releases/                       # az előző kiadás neve
ln -sfn releases/<előző> current.tmp && mv -Tf current.tmp current
```

Utána a webes PHP gyorsítótárát is üríteni kell (különben a régi kód fut tovább):

```bash
cd ~/balatoninyaralas/current/public
echo '<?php echo opcache_reset() ? "ok" : "nem"; clearstatcache(true);' > ures-cache.php
curl -s https://mybalatonholiday.com/ures-cache.php; echo
rm ures-cache.php
```

Ha az adatbázist is vissza kell állítani (a migráció előtti mentésből):

```bash
gunzip < shared/backups/<kiadás>.sql.gz | mariadb -u <felhasználó>_balaton -p <felhasználó>_balaton
```

## A tarhely.eu tárhely sajátosságai (CloudLinux + CageFS, Jailed SSH)

Az első telepítéskor derültek ki; a telepítő már kezeli őket:

- **Nincs `rsync`** a szerveren → a kiadás `tar.gz`-ként megy fel SSH-n (`deploy.yml`).
- **Nincs `/dev/fd`** → a szerveren futó scriptben nem használható process substitution (`< <(...)`).
- A PHP `symlink()` megbízhatatlan → a `public/storage` linket a script `ln`-nel készíti, nem `artisan storage:link`-kel.
- A `mysqldump` név elavult → a mentés a `mariadb-dump`-ot használja, ha van.
- **A webes PHP (OPcache) a régi kiadás kódját tartja meg** a `current` átfordítása után is (a parancssor már az újat látja) → a telepítő egy egyszer használatos, véletlen nevű szkripttel üríti a gyorsítótárat (`OPcache ürítése: ok` a naplóban). Ha nem `ok`, kézzel: lásd a Visszagörgetés alatti parancsot.
- **Képfeltöltés mérete**: a médiatár képenként 10 MB-ot fogad el, ehhez a cPanel → *MultiPHP INI Editor*-ban (ea-php84) `upload_max_filesize = 10M` és `post_max_size = 64M` kell (a feltöltőoldalon egyszerre 10 kép), `memory_limit` legalább 256M (a 24 MP-es kép feldolgozásához).
- Az `activate-release.sh` hibánál kiírja a sor számát és a parancsot (`HIBA a(z) N. sorban: …`).

## Biztonság

- A repó nyilvános, így az Actions-napló is: a telepítő jelszót, `.env`-tartalmat nem ír ki; a mentés jelszava 0600-as ideiglenes fájlból megy, parancssorba nem kerül.
- `.env`, kulcs, jelszó soha nem kerül a repóba; titkok csak GitHub Secretsben és a szerver `shared/.env`-jében.
- Claude Code nem futtat `ssh`/`rsync`/`scp` parancsot a tárhely felé – csak a GitHub Actions telepít.
- A jelszavas védelem (ha be van kapcsolva) a `/mcp` és `/oauth` utakat is védi: a claude.ai connector addig nem fog működni (4. ütemtervi lépésnél kezelni kell).
