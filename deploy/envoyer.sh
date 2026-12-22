#!/usr/bin/env bash
# =============================================================================
# CITYWORK — envoi d'une version depuis le poste de développement (Git Bash).
#
#   deploy/envoyer.sh utilisateur@ip-du-vps [révision]      (révision par défaut : HEAD)
#
# Construit l'archive de la révision committée (git archive : ni .env, ni vendor,
# ni node_modules), l'envoie par SSH et lance deployer.sh sur le serveur.
# Le compte SSH doit pouvoir lancer « sudo -u citywork » (voir docs/DEPLOIEMENT.md).
# =============================================================================
set -Eeuo pipefail

CIBLE="${1:-}"
REVISION="${2:-HEAD}"
[[ -n "$CIBLE" ]] || { sed -n '2,10p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }
cd "$(git rev-parse --show-toplevel)"

if [[ -n "$(git status --porcelain)" ]]; then
    echo "Attention : des modifications non committées ne seront pas envoyées."
fi
court="$(git rev-parse --short "$REVISION")"
archive="$(mktemp -t citywork-XXXXXX).tar.gz"
trap 'rm -f "$archive"' EXIT

echo "==> Archive de $court"
git archive --format=tar "$REVISION" > "${archive%.gz}"
# Révision déployée, lisible sur le serveur (fichier REVISION).
tmp="$(mktemp -d)"; echo "$court" > "$tmp/REVISION"
tar -rf "${archive%.gz}" -C "$tmp" REVISION && rm -rf "$tmp"
gzip -9 -c "${archive%.gz}" > "$archive" && rm -f "${archive%.gz}"

distant="/tmp/citywork-$court.tar.gz"
echo "==> Envoi vers $CIBLE"
scp -q "$archive" "$CIBLE:$distant"
echo "==> Déploiement"
ssh -t "$CIBLE" "chmod 644 $distant && sudo -u citywork -H /var/www/citywork/bin/deployer.sh --archive $distant; code=\$?; rm -f $distant; exit \$code"
