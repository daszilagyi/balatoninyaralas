# Telepítés (tarhely.eu, cPanel)

A telepítést **csak a GitHub Actions** végzi (`.github/workflows/deploy.yml`):

| Esemény | Cél |
| --- | --- |
| push a `staging` ágra | staging (tesztoldal, jelszóval védett, noindex) |
| GitHub Release közzététele (a `main`-ről) | éles |
| Actions → Telepítés → *Run workflow* | a választott környezet (élesre csak `main`-ről vagy tagről) |

Minden telepítés előtt lefutnak a tesztek (SQLite, MySQL 8, MariaDB 10.6). Ha bármelyik bukik, nincs telepítés.

## Mappaszerkezet a szerveren

Környezetenként egy mappa (`DEPLOY_PATH`), például `/home/<felhasználó>/staging` és `/home/<felhasználó>/eles`:

```
DEPLOY_PATH/
├── releases/20261205-101500-abc1234/   ← kiadások (az utolsó 5 marad)
├── shared/
│   ├── .env                            ← kézzel, egyszer (lásd lent)
│   ├── .htpasswd                       ← staging jelszó (a telepítő írja)
│   └── storage/                        ← feltöltések, naplók, cache
└── current -> releases/…               ← az aktív kiadás
```

A **dokumentumgyökér: `DEPLOY_PATH/current/public`**.

## Egyszeri beállítás

### 1. SSH-kulcs a telepítéshez

A saját gépeden (Git Bash):

```bash
ssh-keygen -t ed25519 -N "" -C "github-actions-deploy" -f ~/.ssh/balatoninyaralas_deploy
```

cPanel → **SSH Access** → *Manage SSH Keys* → *Import Key*: a `~/.ssh/balatoninyaralas_deploy.pub` tartalma (a privát kulcs mezőt hagyd üresen) → *Manage* → **Authorize**.

Az SSH-kiszolgáló címe és portja a cPanelben (vagy a tarhely.eu ügyfélkapuban) található. A gazdagép kulcsa:

```bash
ssh-keyscan -p <port> <host>
```

### 2. Adatbázis

cPanel → **MySQL Databases**: környezetenként külön adatbázis és felhasználó, minden jogosultsággal.

### 3. Domain és dokumentumgyökér

- **Staging:** cPanel → *Domains* → `staging.<domain>` létrehozása, dokumentumgyökér: `staging/current/public`.
- **Éles:** a domain dokumentumgyökere `eles/current/public`. Ha a fő domain gyökere nem módosítható (`public_html`), az első sikeres telepítés után a `public_html` mappát (mentés után) egy symlinkre kell cserélni: `ln -s eles/current/public public_html` – ezt egyeztessük előtte.
- SSL: cPanel → *SSL/TLS Status* → AutoSSL mindkét domainre.

### 4. `shared/.env`

cPanel → *File Manager*: hozd létre a `DEPLOY_PATH/shared/.env` fájlt. Az `APP_KEY`-t a saját gépeden generáld: `php artisan key:generate --show`.

```dotenv
APP_NAME="My Balaton Holiday"
APP_ENV=staging            # élesen: production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://staging.<domain>
APP_LOCALE=hu
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=hu_HU

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<cpanelfelhasznalo_adatbazis>
DB_USERNAME=<cpanelfelhasznalo_felhasznalo>
DB_PASSWORD=<jelszó>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=<smtp>
MAIL_PORT=465
MAIL_USERNAME=<...>
MAIL_PASSWORD=<...>
MAIL_FROM_ADDRESS=<...>
MAIL_FROM_NAME="${APP_NAME}"

SITE_INDEXABLE=false       # staging: MINDIG false
ADMIN_EMAILS=<e-mail1>,<e-mail2>

# Csak az első telepítés seedjéhez, utána töröld:
SEED_ADMIN_PASSWORD=<erős jelszó>
```

### 5. GitHub Environments és secretek

GitHub → *Settings* → *Environments*: `staging` és `production`. A `production`-nál érdemes *Required reviewers*-t és *Deployment branches and tags: main + tagek*-et beállítani.

Secretek környezetenként (a `gh` CLI-vel, a saját gépeden):

```bash
ENV=staging   # majd: production
gh secret set SSH_HOST        --env $ENV --body "<host>"
gh secret set SSH_PORT        --env $ENV --body "<port>"
gh secret set SSH_USER        --env $ENV --body "<cpanel felhasználó>"
gh secret set SSH_PRIVATE_KEY --env $ENV < ~/.ssh/balatoninyaralas_deploy
ssh-keyscan -p <port> <host> | gh secret set SSH_KNOWN_HOSTS --env $ENV
gh secret set DEPLOY_PATH     --env $ENV --body "/home/<felhasználó>/staging"
gh secret set PHP_BIN         --env $ENV --body "/opt/cpanel/ea-php84/root/usr/bin/php"
# csak staging:
gh secret set BASIC_AUTH_USER     --env staging --body "<név>"
gh secret set BASIC_AUTH_PASSWORD --env staging --body "<jelszó>"
```

A `PHP_BIN` a szerver PHP 8.4 parancssori binárisa (cPanel → *Terminal*: `ls /opt/cpanel/ | grep php` vagy `which php`). Kell hozzá az `intl` kiterjesztés (cPanel → *Select PHP Version* / *MultiPHP*).

### 6. Cron

cPanel → **Cron Jobs**, környezetenként:

```
* * * * * /opt/cpanel/ea-php84/root/usr/bin/php /home/<felhasználó>/staging/current/artisan schedule:run >> /dev/null 2>&1
```

### 7. Első telepítés

1. Push a `staging` ágra (vagy *Run workflow* → staging, **seed: igen**).
2. Seed után a `SEED_ADMIN_PASSWORD` sort töröld a `shared/.env`-ből.
3. Belépés: `https://staging.<domain>/admin`.

## Éles kiadás

```bash
gh release create v0.1.0 --target main --generate-notes
```

## Visszagörgetés

cPanel → *Terminal*:

```bash
cd ~/eles
ls releases/                       # az előző kiadás neve
ln -sfn releases/<előző> current.tmp && mv -Tf current.tmp current
```

Az adatbázis-migrációk nem gördülnek vissza automatikusan; visszafelé nem kompatibilis migráció előtt mentés kell.

## Biztonság

- A repó nyilvános: az Actions-napló is az. A telepítő ezért jelszót, `.env`-tartalmat nem ír ki.
- `.env`, kulcs, jelszó soha nem kerül a repóba; titkok csak GitHub Secretsben és a szerver `shared/.env`-jében.
- Claude Code nem futtat `ssh`/`rsync`/`scp` parancsot a tárhely felé – csak a GitHub Actions telepít.
- Megjegyzés a 4. lépéshez (MCP): a staging Basic auth a `/mcp` és `/oauth` utakat is védi; a claude.ai connector stagingen ezért nem fog működni, amíg ezeket ki nem vesszük a védelem alól.
