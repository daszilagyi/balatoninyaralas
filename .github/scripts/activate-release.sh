#!/usr/bin/env bash
# A szerveren fut (a GitHub Actions küldi SSH-n): az új kiadás bekötése és élesítése.
# Paraméterek: DEPLOY_PATH RELEASE PHP_BIN PROTECT SEED
#
# Mappaszerkezet:
#   $DEPLOY_PATH/releases/<kiadás>/   – a feltöltött kód (az utolsó 5 marad)
#   $DEPLOY_PATH/shared/.env          – környezeti beállítások (kézzel, egyszer)
#   $DEPLOY_PATH/shared/storage/      – feltöltések, naplók, cache (kiadások között közös)
#   $DEPLOY_PATH/shared/backups/      – adatbázis-mentés minden telepítés előtt (az utolsó 10 marad)
#   $DEPLOY_PATH/current -> releases/<kiadás>   – a dokumentumgyökér: current/public
#
# Nyilvános repó: a kimenet az Actions-naplóba kerül – jelszót, .env-tartalmat nem írunk ki.
set -euo pipefail
# Ha egy parancs hibával áll le, kiírjuk, hol (a parancsokban nincs titok).
trap 'echo "HIBA a(z) $LINENO. sorban: $BASH_COMMAND (kilépési kód: $?)"' ERR

DEPLOY_PATH="$1"
RELEASE="$2"
PHP="$3"
PROTECT="${4:-0}"
SEED="${5:-0}"
KEEP_RELEASES=5
KEEP_BACKUPS=10

cd "$DEPLOY_PATH"
SHARED="$(pwd)/shared"
NEW="releases/$RELEASE"

fail() {
    echo "HIBA: $1"
    rm -rf "$DEPLOY_PATH/$NEW"
    exit 1
}

[ -d "$NEW" ] || { echo "HIBA: hiányzó kiadás: $NEW"; exit 1; }
[ -f shared/.env ] || fail "$SHARED/.env nem létezik. Hozd létre a docs/telepites.md alapján, majd indítsd újra."

# --- Közös storage és .env -------------------------------------------------
mkdir -p shared/storage/app/public shared/storage/framework/cache/data \
         shared/storage/framework/sessions shared/storage/framework/views \
         shared/storage/logs shared/storage/fonts shared/backups
chmod 700 shared/backups
rm -rf "$NEW/storage"
ln -s ../../shared/storage "$NEW/storage"
ln -sfn ../../shared/.env "$NEW/.env"
mkdir -p "$NEW/bootstrap/cache"

# --- Jelszavas védelem (opcionális) -----------------------------------------
if [ "$PROTECT" = "1" ]; then
    [ -f shared/.htpasswd ] || fail "hiányzik a shared/.htpasswd."
    {
        echo "# Jelszavas védelem – a telepítő írja, ne szerkeszd (kikapcsolás: BASIC_AUTH_* secretek törlése)"
        echo "AuthType Basic"
        echo "AuthName \"Hamarosan\""
        echo "AuthUserFile $SHARED/.htpasswd"
        echo "Require valid-user"
        echo
        cat "$NEW/public/.htaccess"
    } > "$NEW/public/.htaccess.tmp"
    mv "$NEW/public/.htaccess.tmp" "$NEW/public/.htaccess"
else
    rm -f shared/.htpasswd
fi

cd "$NEW"

# --- Adatbázis-mentés a migráció előtt --------------------------------------
# A kapcsolódási adatok a shared/.env-ből (a Laravel saját .env-olvasójával). MySQL/MariaDB
# esetén a PHP írja meg a mysqldump beállításfájlját (0600), a jelszó így nem kerül
# parancssorba vagy naplóba. Kimenet: "<kapcsolat> <adatbázis>".
CNF="$SHARED/backups/.my.cnf"
# A CageFS-ben nincs /dev/fd, ezért process substitution (< <(...)) helyett változóba olvasunk.
DB_INFO="$("$PHP" -r '
    require "vendor/autoload.php";
    $e = Dotenv\Dotenv::createArrayBacked(getcwd(), ".env")->load();
    $conn = $e["DB_CONNECTION"] ?? "";
    if (in_array($conn, ["mysql", "mariadb"], true)) {
        $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
        $cnf = "[client]\nhost=".$q($e["DB_HOST"] ?? "localhost")."\nport=".(int) ($e["DB_PORT"] ?? 3306)
            ."\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")."\n";
        $file = $argv[1];
        touch($file);
        chmod($file, 0600);
        file_put_contents($file, $cnf);
    }
    echo $conn, " ", base64_encode($e["DB_DATABASE"] ?? ""), "\n";
' "$CNF" | tr -d '\r')" || DB_INFO=""
DB_CONNECTION="${DB_INFO%% *}"
DB_NAME="${DB_INFO#* }"
[ -n "${DB_CONNECTION:-}" ] || { rm -f "$CNF"; fail "a shared/.env nem olvasható, vagy hiányzik a DB_CONNECTION."; }
DB_NAME="$(printf '%s' "$DB_NAME" | base64 -d)"

if [ "$DB_CONNECTION" = "mysql" ] || [ "$DB_CONNECTION" = "mariadb" ]; then
    DUMP="$(command -v mariadb-dump || command -v mysqldump || true)"
    [ -n "$DUMP" ] || { rm -f "$CNF"; fail "a mariadb-dump / mysqldump nem érhető el a szerveren – mentés nélkül nem migrálunk."; }

    BACKUP="$SHARED/backups/$RELEASE.sql.gz"
    if (umask 077 && "$DUMP" --defaults-extra-file="$CNF" --single-transaction --quick --no-tablespaces \
        "$DB_NAME" | gzip > "$BACKUP"); then
        rm -f "$CNF"
        echo "Adatbázis-mentés kész: backups/$RELEASE.sql.gz"
    else
        rm -f "$CNF" "$BACKUP"
        fail "az adatbázis-mentés nem sikerült – nem migrálunk."
    fi

    ls -1 "$SHARED/backups/"*.sql.gz 2>/dev/null | sort | head -n -"$KEEP_BACKUPS" | xargs -r rm -f
fi

# --- Laravel ----------------------------------------------------------------
# public/storage → storage/app/public; bash-sel, mert megosztott tárhelyen a PHP symlink() gyakran tiltott.
ln -sfn ../storage/app/public public/storage
"$PHP" artisan migrate --force --no-interaction

# Claude-kapcsolódás (OAuth): a Passport kulcsai egyszer készülnek, a közös storage-ban maradnak.
if [ ! -f storage/oauth-private.key ]; then
    "$PHP" artisan passport:keys --no-interaction
fi

if [ "$SEED" = "1" ]; then
    "$PHP" artisan db:seed --force --no-interaction
fi

"$PHP" artisan optimize
"$PHP" artisan filament:optimize
"$PHP" artisan site:build

# --- Átfordítás: a current symlink atomikus cseréje (leállás nélkül) --------
cd "$DEPLOY_PATH"
ln -sfn "$NEW" current.tmp
mv -Tf current.tmp current
echo "Aktív kiadás: $RELEASE"

# --- A webes PHP kód-gyorsítótárának (OPcache) ürítése ---------------------
# A tárhely PHP-folyamatai a lefordított kódot a régi kiadás útvonalával tartják
# meg, így a current átfordítását nem veszik észre (2026-12-07: napokig a régi
# kiadás futott). Egy véletlen nevű, egyszer használatos szkript a weben keresztül
# üríti a gyorsítótárat, majd azonnal törlődik.
APP_URL="$(grep -E '^APP_URL=' "$SHARED/.env" | tail -n1 | cut -d= -f2- | tr -d '"'"'"' \r')"
RESET_FILE="opcache-$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n').php"
printf '%s' '<?php echo function_exists("opcache_reset") && opcache_reset() ? "ok" : "nincs"; clearstatcache(true);' > "$NEW/public/$RESET_FILE"
RESET_RESULT="$(curl -fsS --max-time 20 "$APP_URL/$RESET_FILE" 2>/dev/null || echo "sikertelen")"
rm -f "$NEW/public/$RESET_FILE"
echo "OPcache ürítése: $RESET_RESULT"
if [ "$RESET_RESULT" != "ok" ]; then
    echo "::warning::A webes PHP gyorsítótára nem ürült; a régi kiadás futhat tovább. Kézi ürítés: docs/telepites.md"
fi

# A sor-feldolgozó a következő cron-futásnál már az új kódot tölti be.
"$PHP" current/artisan queue:restart >/dev/null || true

# --- Régi kiadások törlése (visszagörgetéshez az utolsó $KEEP_RELEASES marad) ---
ls -1d releases/*/ 2>/dev/null | sort | head -n -"$KEEP_RELEASES" | while read -r old; do
    [ "$(readlink -f "$old")" = "$(readlink -f current)" ] && continue
    rm -rf "$old"
done
