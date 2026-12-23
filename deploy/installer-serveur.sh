#!/usr/bin/env bash
# =============================================================================
# CITYWORK — installation d'un VPS Ubuntu 24.04 LTS (à lancer une seule fois, en root).
#
#   bash installer-serveur.sh --domaine app.exemple.tn --archive /root/citywork.tar.gz \
#        [--email-https admin@exemple.tn] [--ssh-port 22]
#
# Installe Nginx, PHP 8.3-FPM, MySQL 8, Redis, Node 22, Composer, Supervisor, Certbot,
# pare-feu (UFW), fail2ban et mises à jour de sécurité automatiques ; crée l'utilisateur
# « citywork », la base, le .env (secrets générés), le worker, les tâches cron et les
# sauvegardes ; puis déploie la première version et initialise l'application.
# Relançable : les étapes déjà faites sont conservées (les secrets ne sont jamais régénérés).
# =============================================================================
set -Eeuo pipefail

DOMAINE=""
ARCHIVE=""
EMAIL_HTTPS=""
SSH_PORT="22"
APP_DIR="/var/www/citywork"
APP_USER="citywork"
SAUVEGARDES="/var/backups/citywork"
PHP_V="8.3"
SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

usage() { sed -n '2,15p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }
etape() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
info() { printf '    %s\n' "$*"; }
erreur() { printf '\033[1;31mErreur : %s\033[0m\n' "$*" >&2; exit 1; }
trap 'erreur "échec ligne $LINENO (commande : $BASH_COMMAND)"' ERR

while [[ $# -gt 0 ]]; do
    case "$1" in
        --domaine) DOMAINE="${2:-}"; shift 2 ;;
        --archive) ARCHIVE="${2:-}"; shift 2 ;;
        --email-https) EMAIL_HTTPS="${2:-}"; shift 2 ;;
        --ssh-port) SSH_PORT="${2:-}"; shift 2 ;;
        -h|--help) usage ;;
        *) erreur "option inconnue : $1" ;;
    esac
done

[[ $EUID -eq 0 ]] || erreur "lancer en root (sudo -i)."
[[ -n "$DOMAINE" ]] || erreur "--domaine est obligatoire (ex. app.citywork.tn)."
[[ "$DOMAINE" =~ ^[A-Za-z0-9.-]+$ ]] || erreur "domaine invalide : $DOMAINE"
[[ -n "$ARCHIVE" && -f "$ARCHIVE" ]] || erreur "--archive doit désigner l'archive du code (git archive)."
# shellcheck disable=SC1091
. /etc/os-release
[[ "${ID:-}" == "ubuntu" && "${VERSION_ID:-}" == "24.04" ]] || erreur "prévu pour Ubuntu 24.04 (trouvé : ${PRETTY_NAME:-inconnu})."

export DEBIAN_FRONTEND=noninteractive
secret() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-32}"; }

# -----------------------------------------------------------------------------
etape "Paquets système"
apt-get update -q
apt-get upgrade -yq
apt-get install -yq --no-install-recommends \
    ca-certificates curl gnupg git unzip zip acl cron logrotate rsync \
    nginx mysql-server redis-server supervisor \
    "php${PHP_V}-fpm" "php${PHP_V}-cli" "php${PHP_V}-mysql" "php${PHP_V}-mbstring" "php${PHP_V}-xml" \
    "php${PHP_V}-curl" "php${PHP_V}-zip" "php${PHP_V}-gd" "php${PHP_V}-intl" "php${PHP_V}-bcmath" \
    "php${PHP_V}-redis" "php${PHP_V}-opcache" "php${PHP_V}-soap" \
    ufw fail2ban unattended-upgrades certbot python3-certbot-nginx

etape "Node.js 22 (compilation des feuilles de style et scripts)"
if ! command -v node >/dev/null || [[ "$(node -v)" != v22* ]]; then
    install -d -m 0755 /etc/apt/keyrings
    curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor --yes -o /etc/apt/keyrings/nodesource.gpg
    echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_22.x nodistro main" > /etc/apt/sources.list.d/nodesource.list
    apt-get update -q && apt-get install -yq nodejs
fi
info "node $(node -v)"

etape "Composer (installateur officiel, signature vérifiée)"
if ! command -v composer >/dev/null; then
    attendu="$(curl -fsSL https://composer.github.io/installer.sig)"
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    obtenu="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    [[ "$attendu" == "$obtenu" ]] || { rm -f /tmp/composer-setup.php; erreur "signature de l'installateur Composer invalide."; }
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi
info "$(composer --version 2>/dev/null | head -1)"

etape "Mémoire d'échange (si moins de 2 Go de RAM)"
ram_mo=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
if [[ $ram_mo -lt 2000 ]] && ! swapon --show | grep -q .; then
    fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    info "swap de 2 Go créé (RAM : ${ram_mo} Mo)"
else
    info "rien à faire (RAM : ${ram_mo} Mo)"
fi

# -----------------------------------------------------------------------------
etape "Utilisateur ${APP_USER} et dossiers"
id "$APP_USER" >/dev/null 2>&1 || useradd --system --create-home --home-dir "/home/${APP_USER}" --shell /bin/bash "$APP_USER"
install -d -o "$APP_USER" -g "$APP_USER" -m 0755 "$APP_DIR" "$APP_DIR/releases" "$APP_DIR/shared" "$APP_DIR/bin"
for d in app/private app/public framework/cache/data framework/sessions framework/views logs; do
    install -d -o "$APP_USER" -g "$APP_USER" -m 0775 "$APP_DIR/shared/storage/$d"
done
install -d -o "$APP_USER" -g "$APP_USER" -m 0700 "$SAUVEGARDES"
install -o "$APP_USER" -g "$APP_USER" -m 0755 "$SOURCE_DIR/deployer.sh" "$SOURCE_DIR/sauvegarder.sh" "$APP_DIR/bin/"
# Nginx (www-data) lit les fichiers publics ; PHP tourne sous l'utilisateur citywork.
usermod -aG "$APP_USER" www-data

etape "MySQL : base et utilisateur"
ENV_FILE="$APP_DIR/shared/.env"
if [[ -f "$ENV_FILE" ]]; then
    DB_PASS="$(grep -E '^DB_PASSWORD=' "$ENV_FILE" | cut -d= -f2-)"
else
    DB_PASS="$(secret 32)"
fi
mysql --protocol=socket -uroot <<SQL
CREATE DATABASE IF NOT EXISTS citywork CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'citywork'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER 'citywork'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON citywork.* TO 'citywork'@'localhost';
FLUSH PRIVILEGES;
SQL
cat > /etc/mysql/mysql.conf.d/99-citywork.cnf <<'CNF'
[mysqld]
bind-address = 127.0.0.1
mysqlx = OFF
default-time-zone = '+01:00'
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
innodb_buffer_pool_size = 256M
CNF
systemctl restart mysql
# Identifiants pour mysqldump (sauvegardes), lisibles par citywork seul.
install -o "$APP_USER" -g "$APP_USER" -m 0600 /dev/null "/home/${APP_USER}/.my.cnf"
printf '[client]\nuser=citywork\npassword=%s\n\n[mysqldump]\nuser=citywork\npassword=%s\n' "$DB_PASS" "$DB_PASS" > "/home/${APP_USER}/.my.cnf"

etape "Redis : accès local protégé par mot de passe"
if [[ -f "$ENV_FILE" ]] && grep -qE '^REDIS_PASSWORD=.{16,}' "$ENV_FILE" && ! grep -q '^REDIS_PASSWORD=changez-moi' "$ENV_FILE"; then
    REDIS_PASS="$(grep -E '^REDIS_PASSWORD=' "$ENV_FILE" | cut -d= -f2-)"
else
    REDIS_PASS="$(secret 40)"
fi
cat > /etc/redis/citywork.conf <<CONF
bind 127.0.0.1 -::1
protected-mode yes
requirepass ${REDIS_PASS}
maxmemory 256mb
maxmemory-policy noeviction
CONF
chown redis:redis /etc/redis/citywork.conf && chmod 0640 /etc/redis/citywork.conf
grep -q '^include /etc/redis/citywork.conf' /etc/redis/redis.conf || echo 'include /etc/redis/citywork.conf' >> /etc/redis/redis.conf
systemctl restart redis-server

etape "Fichier .env de production"
if [[ ! -f "$ENV_FILE" ]]; then
    tmp="$(mktemp -d)"
    tar -xzf "$ARCHIVE" -C "$tmp" .env.production.example
    install -o "$APP_USER" -g "$APP_USER" -m 0640 "$tmp/.env.production.example" "$ENV_FILE"
    rm -rf "$tmp"
    APP_KEY="base64:$(openssl rand -base64 32)"
    set_env() { sed -i "s|^$1=.*|$1=$2|" "$ENV_FILE"; }
    set_env APP_KEY "$APP_KEY"
    set_env APP_URL "https://${DOMAINE}"
    set_env DB_PASSWORD "$DB_PASS"
    set_env REDIS_PASSWORD "$REDIS_PASS"
    set_env MAIL_EHLO_DOMAIN "$DOMAINE"
    set_env CITYWORK_SAUVEGARDES "$SAUVEGARDES"
    info "créé : $ENV_FILE (APP_KEY, mots de passe MySQL et Redis générés)"
    info "À compléter ensuite : MAIL_PASSWORD (et MAIL_* si l'hébergeur diffère)."
else
    info "conservé : $ENV_FILE"
fi
chown "$APP_USER":"$APP_USER" "$ENV_FILE" && chmod 0640 "$ENV_FILE"

# -----------------------------------------------------------------------------
etape "PHP ${PHP_V} : réglages et pool dédié"
install -m 0644 "$SOURCE_DIR/php/citywork.ini" "/etc/php/${PHP_V}/fpm/conf.d/99-citywork.ini"
install -m 0644 "$SOURCE_DIR/php/citywork-cli.ini" "/etc/php/${PHP_V}/cli/conf.d/99-citywork.ini"
install -m 0644 "$SOURCE_DIR/php/pool.conf" "/etc/php/${PHP_V}/fpm/pool.d/citywork.conf"
rm -f "/etc/php/${PHP_V}/fpm/pool.d/www.conf"
systemctl restart "php${PHP_V}-fpm"

etape "Droits limités de redémarrage pour le déploiement"
cat > /etc/sudoers.d/citywork <<SUDO
${APP_USER} ALL=(root) NOPASSWD: /usr/bin/systemctl reload php${PHP_V}-fpm
SUDO
chmod 0440 /etc/sudoers.d/citywork
visudo -cf /etc/sudoers.d/citywork >/dev/null

etape "Première version de l'application"
install -o "$APP_USER" -g "$APP_USER" -m 0640 "$ARCHIVE" "/home/${APP_USER}/citywork-initial.tar.gz"
sudo -u "$APP_USER" -H "$APP_DIR/bin/deployer.sh" --archive "/home/${APP_USER}/citywork-initial.tar.gz" --sans-controle
rm -f "/home/${APP_USER}/citywork-initial.tar.gz"

etape "Nginx"
sed "s/__DOMAINE__/${DOMAINE}/g" "$SOURCE_DIR/nginx/citywork.conf" > /etc/nginx/sites-available/citywork.conf
ln -sfn /etc/nginx/sites-available/citywork.conf /etc/nginx/sites-enabled/citywork.conf
rm -f /etc/nginx/sites-enabled/default
install -m 0644 "$SOURCE_DIR/nginx/securite.conf" /etc/nginx/conf.d/citywork-securite.conf
nginx -t
systemctl reload nginx

etape "File d'attente (Supervisor), planificateur et sauvegardes (cron)"
install -m 0644 "$SOURCE_DIR/supervisor/citywork-worker.conf" /etc/supervisor/conf.d/citywork-worker.conf
supervisorctl reread >/dev/null && supervisorctl update
cat > /etc/cron.d/citywork <<CRON
# CITYWORK — planificateur Laravel (relances, témoin) et sauvegarde quotidienne.
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * ${APP_USER} cd ${APP_DIR}/current && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * ${APP_USER} ${APP_DIR}/bin/sauvegarder.sh >> ${APP_DIR}/shared/storage/logs/sauvegardes.log 2>&1
CRON
chmod 0644 /etc/cron.d/citywork

etape "Pare-feu, fail2ban et mises à jour de sécurité"
ufw allow "${SSH_PORT}/tcp" >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null
systemctl enable --now fail2ban >/dev/null
printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' > /etc/apt/apt.conf.d/20auto-upgrades
info "ports ouverts : ${SSH_PORT} (SSH), 80 et 443"

etape "HTTPS (Let's Encrypt)"
ip_serveur="$(curl -fsS4 https://api.ipify.org 2>/dev/null || true)"
ip_domaine="$(getent ahostsv4 "$DOMAINE" | awk 'NR==1 {print $1}' || true)"
if [[ -n "$EMAIL_HTTPS" && -n "$ip_serveur" && "$ip_serveur" == "$ip_domaine" ]]; then
    certbot --nginx -d "$DOMAINE" --redirect --agree-tos -m "$EMAIL_HTTPS" -n
    info "certificat installé, renouvellement automatique (certbot.timer)"
else
    info "Pas encore de certificat : le domaine ${DOMAINE} doit pointer vers ce serveur (${ip_serveur:-IP inconnue})."
    info "Ensuite : certbot --nginx -d ${DOMAINE} --redirect --agree-tos -m votre@email -n"
fi

etape "Initialisation de l'application"
cd "$APP_DIR/current"
sudo -u "$APP_USER" -H php artisan citywork:installer --no-interaction
cat <<FIN

  Installation terminée.

  1. Créez le premier administrateur :
       sudo -u ${APP_USER} -H php ${APP_DIR}/current/artisan citywork:installer
  2. Complétez MAIL_PASSWORD dans ${ENV_FILE}, puis :
       sudo -u ${APP_USER} -H ${APP_DIR}/bin/deployer.sh --recharger
  3. Vérifiez : sudo -u ${APP_USER} -H php ${APP_DIR}/current/artisan citywork:diagnostic
  4. Copiez APP_KEY (dans ${ENV_FILE}) dans un coffre-fort hors du serveur.

FIN
