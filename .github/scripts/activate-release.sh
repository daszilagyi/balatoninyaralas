#!/usr/bin/env bash
# A szerveren fut (a GitHub Actions küldi SSH-n): az új kiadás bekötése és élesítése.
# Paraméterek: DEPLOY_PATH RELEASE PHP_BIN TARGET SEED
#
# Mappaszerkezet:
#   $DEPLOY_PATH/releases/<kiadás>/   – a feltöltött kód
#   $DEPLOY_PATH/shared/.env          – környezeti beállítások (kézzel, egyszer)
#   $DEPLOY_PATH/shared/storage/      – feltöltések, naplók, cache (kiadások között közös)
#   $DEPLOY_PATH/current -> releases/<kiadás>   – a dokumentumgyökér: current/public
set -euo pipefail

DEPLOY_PATH="$1"
RELEASE="$2"
PHP="$3"
TARGET="$4"
SEED="${5:-0}"
KEEP=5

cd "$DEPLOY_PATH"
NEW="releases/$RELEASE"

[ -d "$NEW" ] || { echo "Hiányzó kiadás: $NEW"; exit 1; }

if [ ! -f shared/.env ]; then
    echo "HIBA: $DEPLOY_PATH/shared/.env nem létezik. Hozd létre a docs/telepites.md alapján, majd indítsd újra."
    rm -rf "$NEW"
    exit 1
fi

# Közös storage és .env
mkdir -p shared/storage/app/public shared/storage/framework/cache/data \
         shared/storage/framework/sessions shared/storage/framework/views shared/storage/logs
rm -rf "$NEW/storage"
ln -s ../../shared/storage "$NEW/storage"
ln -sfn ../../shared/.env "$NEW/.env"
mkdir -p "$NEW/bootstrap/cache"

# Staging: jelszavas védelem a statikus fájlokra is (a .htaccess elejére).
if [ "$TARGET" = "staging" ]; then
    [ -f shared/.htpasswd ] || { echo "HIBA: hiányzik a shared/.htpasswd (staging jelszó)."; rm -rf "$NEW"; exit 1; }
    {
        echo "# Staging – jelszavas védelem (a telepítő írja, ne szerkeszd)"
        echo "AuthType Basic"
        echo "AuthName \"Staging\""
        echo "AuthUserFile $(cd shared && pwd)/.htpasswd"
        echo "Require valid-user"
        echo
        cat "$NEW/public/.htaccess"
    } > "$NEW/public/.htaccess.tmp"
    mv "$NEW/public/.htaccess.tmp" "$NEW/public/.htaccess"
fi

cd "$NEW"

"$PHP" artisan storage:link --force >/dev/null
"$PHP" artisan migrate --force --no-interaction

if [ "$SEED" = "1" ]; then
    "$PHP" artisan db:seed --force --no-interaction
fi

"$PHP" artisan optimize
"$PHP" artisan filament:optimize
"$PHP" artisan site:build

# Átfordítás: a current symlink atomikus cseréje (leállás nélkül).
cd "$DEPLOY_PATH"
ln -sfn "$NEW" current.tmp
mv -Tf current.tmp current
echo "Aktív kiadás: $RELEASE ($TARGET)"

# A futó sor-feldolgozó a következő cron-futásnál már az új kódot tölti be.
"$PHP" current/artisan queue:restart >/dev/null || true

# Régi kiadások törlése (az utolsó $KEEP marad – visszagörgetéshez).
ls -1d releases/*/ 2>/dev/null | sort | head -n -"$KEEP" | while read -r old; do
    [ "$(readlink -f "$old")" = "$(readlink -f current)" ] && continue
    rm -rf "$old"
done
