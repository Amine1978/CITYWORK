#!/usr/bin/env bash
# =============================================================================
# CITYWORK — sauvegarde quotidienne (cron 02:30, utilisateur citywork).
#
# Une archive /var/backups/citywork/citywork-AAAAMMJJ-HHMM.tar.gz contient :
#   base.sql.gz   la base MySQL (mysqldump --single-transaction, sans verrou) ;
#   storage.tar   storage/app (signatures, contrats signés, logo, relevés importés) ;
#   env           le .env, dont APP_KEY : sans elle, CIN et matricules sont illisibles.
# Les archives de plus de 14 jours sont supprimées. Copie distante facultative :
#   echo 'DISTANT=sauvegarde@serveur:/chemin/' > ~/.citywork-sauvegarde   (rsync par SSH)
# Restauration : voir docs/DEPLOIEMENT.md.
# =============================================================================
set -Eeuo pipefail
umask 077

APP_DIR="/var/www/citywork"
DOSSIER="${CITYWORK_SAUVEGARDES:-/var/backups/citywork}"
JOURS=14
horodatage="$(date +%Y%m%d-%H%M)"
travail="$(mktemp -d)"
trap 'rm -rf "$travail"' EXIT

echo "[$(date '+%F %T')] Sauvegarde $horodatage"
mysqldump --defaults-file="$HOME/.my.cnf" --single-transaction --quick --routines --no-tablespaces \
    --default-character-set=utf8mb4 citywork | gzip -9 > "$travail/base.sql.gz"
gzip -t "$travail/base.sql.gz"
# Sans les archives ZIP de l'application (déjà des sauvegardes) ni les envois temporaires.
tar -cf "$travail/storage.tar" --exclude='app/private/sauvegardes' --exclude='livewire-tmp' -C "$APP_DIR/shared/storage" app
cp "$APP_DIR/shared/.env" "$travail/env"
[[ -f "$APP_DIR/current/REVISION" ]] && cp "$APP_DIR/current/REVISION" "$travail/REVISION"
basename "$(readlink -f "$APP_DIR/current")" > "$travail/VERSION"

archive="$DOSSIER/citywork-$horodatage.tar.gz"
tar -czf "$archive.part" -C "$travail" .
mv "$archive.part" "$archive"
echo "  $(du -h "$archive" | cut -f1)  $archive"

find "$DOSSIER" -maxdepth 1 -name 'citywork-*.tar.gz' -mtime +"$JOURS" -print -delete | sed 's/^/  supprimée : /'

if [[ -f "$HOME/.citywork-sauvegarde" ]]; then
    # shellcheck disable=SC1091
    . "$HOME/.citywork-sauvegarde"
    if [[ -n "${DISTANT:-}" ]]; then
        rsync -a --delete --include='citywork-*.tar.gz' --exclude='*' -e "ssh -o BatchMode=yes" "$DOSSIER/" "$DISTANT"
        echo "  copie distante : $DISTANT"
    fi
fi
echo "[$(date '+%F %T')] Terminé"
