#!/usr/bin/env bash
# =============================================================================
# CITYWORK — déploiement d'une version (utilisateur citywork, sur le serveur).
#
#   deployer.sh --archive /chemin/citywork.tar.gz   version issue de « git archive »
#   deployer.sh --git URL [--ref main]              version clonée depuis un dépôt
#   deployer.sh --retour                            revient à la version précédente
#   deployer.sh --recharger                         relit le .env (caches, PHP, worker)
#   deployer.sh --liste                             versions installées
#
# Options : --maintenance (page de maintenance pendant les migrations),
#           --sans-controle (pas de contrôle de santé, utilisé à l'installation).
#
# Chaque version est installée dans releases/AAAAMMJJ-HHMMSS, partage .env et storage
# (shared/), puis « current » bascule d'un coup. Les 5 dernières versions sont gardées.
# Si le contrôle de santé échoue après la bascule, la version précédente est rétablie.
# =============================================================================
set -Eeuo pipefail

APP_DIR="/var/www/citywork"
PHP_V="8.3"
GARDER=5
MODE=""
SOURCE=""
REF="main"
MAINTENANCE=0
CONTROLE=1

etape() { printf '\033[1;36m==> %s\033[0m\n' "$*"; }
erreur() { printf '\033[1;31mErreur : %s\033[0m\n' "$*" >&2; exit 1; }
usage() { sed -n '2,18p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }

while [[ $# -gt 0 ]]; do
    case "$1" in
        --archive) MODE="archive"; SOURCE="${2:-}"; shift 2 ;;
        --git) MODE="git"; SOURCE="${2:-}"; shift 2 ;;
        --ref) REF="${2:-}"; shift 2 ;;
        --retour) MODE="retour"; shift ;;
        --recharger) MODE="recharger"; shift ;;
        --liste) MODE="liste"; shift ;;
        --maintenance) MAINTENANCE=1; shift ;;
        --sans-controle) CONTROLE=0; shift ;;
        -h|--help) usage ;;
        *) erreur "option inconnue : $1" ;;
    esac
done
[[ -n "$MODE" ]] || usage
[[ "$(id -un)" == "citywork" ]] || erreur "lancer en tant que citywork : sudo -u citywork -H $0 ..."
cd "$APP_DIR"

actuelle() { [[ -L current ]] && basename "$(readlink -f current)" || true; }

recharger() {
    sudo /usr/bin/systemctl reload "php${PHP_V}-fpm"
    # Les workers finissent leur tâche puis Supervisor les relance sur la nouvelle version.
    php current/artisan queue:restart >/dev/null
}

basculer() {
    ln -sfn "releases/$1" current.tmp
    mv -Tf current.tmp current
    recharger
}

controle_sante() {
    local url hote code
    url="$(grep -E '^APP_URL=' shared/.env | cut -d= -f2- | tr -d '"')"
    hote="${url#*://}"; hote="${hote%%/*}"
    for _ in 1 2 3 4 5; do
        # HTTPS si le certificat est en place, sinon HTTP ; seule une réponse 200 compte.
        code="$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 --resolve "${hote}:443:127.0.0.1" "https://${hote}/up" || true)"
        [[ "$code" == "200" ]] && return 0
        code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -H "Host: ${hote}" http://127.0.0.1/up || true)"
        [[ "$code" == "200" ]] && return 0
        sleep 2
    done
    return 1
}

case "$MODE" in
    liste)
        cur="$(actuelle)"
        for r in $(ls -1 releases | sort -r); do
            [[ "$r" == "$cur" ]] && echo "* $r (en ligne)" || echo "  $r"
        done
        exit 0 ;;
    recharger)
        etape "Relecture du .env"
        (cd current && php artisan optimize:clear >/dev/null && php artisan optimize >/dev/null)
        recharger
        echo "Rechargé : $(actuelle)"
        exit 0 ;;
    retour)
        cur="$(actuelle)"
        prec="$(ls -1 releases | sort | awk -v c="$cur" '$0 < c' | tail -1)"
        [[ -n "$prec" ]] || erreur "aucune version antérieure à $cur."
        etape "Retour de $cur à $prec"
        basculer "$prec"
        echo "En ligne : $prec. Attention : les migrations de $cur ne sont pas annulées."
        exit 0 ;;
esac

# -----------------------------------------------------------------------------
VERSION="$(date +%Y%m%d-%H%M%S)"
CIBLE="releases/$VERSION"
nettoyer_echec() {
    printf '\033[1;31mÉchec : la version %s est abandonnée, %s reste en ligne.\033[0m\n' "$VERSION" "$(actuelle || echo aucune)" >&2
    cd "$APP_DIR" && rm -rf "$CIBLE"
    [[ -L current ]] && php current/artisan up >/dev/null 2>&1 || true
}
trap nettoyer_echec ERR

etape "Récupération du code ($MODE) dans $CIBLE"
mkdir -p "$CIBLE"
if [[ "$MODE" == "archive" ]]; then
    [[ -f "$SOURCE" ]] || erreur "archive introuvable : $SOURCE"
    tar -xzf "$SOURCE" -C "$CIBLE"
else
    git clone --quiet --depth 1 --branch "$REF" "$SOURCE" "$CIBLE"
    git -C "$CIBLE" rev-parse --short HEAD > "$CIBLE/REVISION"
    rm -rf "$CIBLE/.git"
fi

etape "Fichiers partagés (.env, storage)"
rm -rf "$CIBLE/storage"
ln -s ../../shared/storage "$CIBLE/storage"
ln -s ../../shared/.env "$CIBLE/.env"

etape "Dépendances PHP (sans outils de développement)"
(cd "$CIBLE" && composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --quiet)

etape "Feuilles de style et scripts (Vite)"
(cd "$CIBLE" && npm ci --no-audit --no-fund --loglevel=error && npm run build --silent && rm -rf node_modules)

etape "Migrations et caches"
cd "$CIBLE"
if [[ $MAINTENANCE -eq 1 && -L "$APP_DIR/current" ]]; then
    php "$APP_DIR/current/artisan" down --retry=15 --refresh=15 || true
fi
php artisan migrate --force --no-interaction
php artisan storage:link --relative --force >/dev/null
php artisan optimize >/dev/null
cd "$APP_DIR"

etape "Bascule vers $VERSION"
PRECEDENTE="$(actuelle)"
basculer "$VERSION"
php current/artisan up >/dev/null 2>&1 || true
trap - ERR

if [[ $CONTROLE -eq 1 ]]; then
    etape "Contrôle de santé (/up)"
    if ! controle_sante; then
        if [[ -n "$PRECEDENTE" ]]; then
            basculer "$PRECEDENTE"
            erreur "/up ne répond pas : retour automatique à $PRECEDENTE (voir shared/storage/logs)."
        fi
        erreur "/up ne répond pas (aucune version précédente)."
    fi
    php current/artisan citywork:diagnostic || echo "Diagnostic : à examiner (la version reste en ligne)."
fi

etape "Ménage (on garde les $GARDER dernières versions)"
ls -1 releases | sort | head -n -"$GARDER" | while read -r ancienne; do
    [[ "$ancienne" == "$(actuelle)" ]] || rm -rf "releases/$ancienne"
done

printf '\033[1;32mEn ligne : %s\033[0m\n' "$VERSION"
