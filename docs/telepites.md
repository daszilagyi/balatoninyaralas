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

- **PHP-verzió** (CloudLinux): cPanel → **Select PHP Version** → **8.4** → *Extensions* fülön bekapcsolva: `intl`, `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `zip`. A parancssori `php` is ezt a verziót használja.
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

## 5. GitHub Environment és secretek

GitHub → repó → *Settings* → *Environments* → `production`. Ajánlott: *Deployment branches and tags* → **Selected**: `main` és `v*` tagek.

Secretek (a saját gépeden, a `gh` CLI-vel):

```bash
gh secret set SSH_HOST        --env production --body "<host>"
gh secret set SSH_PORT        --env production --body "<port>"
gh secret set SSH_USER        --env production --body "<cpanel-felhasználó>"
gh secret set SSH_PRIVATE_KEY --env production < ~/.ssh/balatoninyaralas_deploy
ssh-keyscan -p <port> <host> 2>/dev/null | gh secret set SSH_KNOWN_HOSTS --env production
gh secret set DEPLOY_PATH     --env production --body "/home/<cpanel-felhasználó>/balatoninyaralas"
gh secret set PHP_BIN         --env production --body "/opt/cpanel/ea-php84/root/usr/bin/php"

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

## 7. Első telepítés

1. A `main`-en legyenek a változások (PR-ek mergelve).
2. GitHub → *Actions* → **Telepítés** → *Run workflow* → branch: `main`, **seed: ✓** → *Run*.
3. Siker után töröld a `SEED_ADMIN_PASSWORD` sort a `shared/.env`-ből.
4. Belépés: `https://<domain>/admin` (az `ADMIN_EMAILS` első címe + a `SEED_ADMIN_PASSWORD`).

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

Ha az adatbázist is vissza kell állítani (a migráció előtti mentésből):

```bash
gunzip < shared/backups/<kiadás>.sql.gz | mysql -u <felhasználó>_balaton -p <felhasználó>_balaton
```

## Biztonság

- A repó nyilvános, így az Actions-napló is: a telepítő jelszót, `.env`-tartalmat nem ír ki; a mentés jelszava 0600-as ideiglenes fájlból megy, parancssorba nem kerül.
- `.env`, kulcs, jelszó soha nem kerül a repóba; titkok csak GitHub Secretsben és a szerver `shared/.env`-jében.
- Claude Code nem futtat `ssh`/`rsync`/`scp` parancsot a tárhely felé – csak a GitHub Actions telepít.
- A jelszavas védelem (ha be van kapcsolva) a `/mcp` és `/oauth` utakat is védi: a claude.ai connector addig nem fog működni (4. ütemtervi lépésnél kezelni kell).
