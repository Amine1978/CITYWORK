# Déploiement de CITYWORK sur un VPS

Cible : un VPS **Ubuntu 24.04 LTS** (2 vCPU, 2 à 4 Go de RAM, 40 Go de disque suffisent). L'installation est directe : Nginx, PHP 8.3-FPM, MySQL 8, Redis, Supervisor et Let's Encrypt. Les fichiers sont dans le dossier `deploy/`.

| Fichier | Rôle |
|---|---|
| `deploy/installer-serveur.sh` | Installation complète du serveur (une seule fois, en root). |
| `deploy/deployer.sh` | Mise en ligne d'une version, retour arrière, rechargement (sur le serveur). |
| `deploy/envoyer.sh` | Envoi d'une version depuis le poste de développement (Git Bash). |
| `deploy/sauvegarder.sh` | Sauvegarde quotidienne : base, fichiers et `.env` (cron 02:30). |
| `deploy/nginx/`, `deploy/php/`, `deploy/supervisor/` | Configuration du site, de PHP-FPM et du worker. |

## Organisation sur le serveur

```
/var/www/citywork/
├── bin/            deployer.sh, sauvegarder.sh
├── current  →      releases/20270310-143000   (version en ligne)
├── releases/       les 5 dernières versions
└── shared/
    ├── .env        configuration et secrets (APP_KEY, mots de passe)
    └── storage/    fichiers : signatures, contrats signés, logo, journaux
/var/backups/citywork/   sauvegardes quotidiennes (14 jours)
```

- L'application tourne sous l'utilisateur système `citywork`, avec un pool PHP-FPM dédié.
- MySQL et Redis n'écoutent qu'en local, et Redis est protégé par un mot de passe.
- Le pare-feu n'ouvre que SSH, 80 et 443. fail2ban protège SSH, et les mises à jour de sécurité s'installent automatiquement.

## 1. Avant l'installation

1. **Le VPS** : Ubuntu 24.04, avec un accès SSH par clé (root, ou un compte sudo).
2. **Le domaine** : créez un enregistrement DNS `A` (par exemple `app.citywork.tn`) qui pointe vers l'adresse IP du VPS. Sans lui, l'installation se fait quand même, mais il n'y aura pas encore de HTTPS.
3. **La boîte d'envoi** des e-mails, chez l'hébergeur du domaine. Voir « Envoi des e-mails » dans le README.

La base installée est **vide** : aucun client, facture ni compte de démonstration n'est copié du poste de développement.

**Services externes** : sur un serveur neuf, SMS et WhatsApp sont en simulation (rien n'est envoyé), El Fatoora est désactivé et le paiement en ligne simulé est refusé. Chacun s'active dans `shared/.env` avec les accès du prestataire, puis `deployer.sh --recharger`.

## 2. Installation (une fois)

Depuis le poste de développement (Git Bash, à la racine du projet) :

```bash
git archive --format=tar.gz -o citywork.tar.gz HEAD
scp citywork.tar.gz root@IP_DU_VPS:/root/
```

Sur le VPS :

```bash
ssh root@IP_DU_VPS
mkdir -p /root/citywork-src && tar -xzf /root/citywork.tar.gz -C /root/citywork-src
bash /root/citywork-src/deploy/installer-serveur.sh \
     --domaine app.citywork.tn --archive /root/citywork.tar.gz --email-https vous@citywork.tn
```

Comptez une dizaine de minutes. Le script :
1. installe les paquets, puis crée l'utilisateur, la base et le `.env`, avec des secrets générés ;
2. met en ligne la première version ;
3. configure Nginx, le worker, le cron et les sauvegardes ;
4. demande le certificat HTTPS si le domaine pointe déjà vers le serveur.

Il peut être relancé sans risque : les secrets existants sont conservés.

Ensuite :

```bash
# 1. Premier administrateur (mot de passe demandé ; --generer pour en tirer un au hasard)
sudo -u citywork -H php /var/www/citywork/current/artisan citywork:installer

# 2. Mot de passe de la boîte d'envoi (MAIL_PASSWORD), puis relecture de la configuration
nano /var/www/citywork/shared/.env
sudo -u citywork -H /var/www/citywork/bin/deployer.sh --recharger
sudo -u citywork -H php /var/www/citywork/current/artisan citywork:mail-test vous@citywork.tn

# 3. Contrôle général
sudo -u citywork -H php /var/www/citywork/current/artisan citywork:diagnostic
```

4. **Copiez la ligne `APP_KEY`** du `.env` dans un coffre-fort (gestionnaire de mots de passe) hors du serveur. Sans elle, les CIN et les matricules fiscaux sont définitivement illisibles.
5. Connectez-vous en **HTTPS**. Les cookies de session sont réservés au HTTPS, donc la connexion n'est possible qu'une fois le certificat en place. Ensuite :
   - activez la double authentification (Profil) ;
   - complétez la Fiche du centre et enregistrez la signature du représentant ;
   - créez les utilisateurs.

**HTTPS plus tard** (quand le DNS pointe vers le serveur) :

```bash
certbot --nginx -d app.citywork.tn --redirect --agree-tos -m vous@citywork.tn -n
```

Le renouvellement est automatique (`certbot.timer`).

## 3. Mettre en ligne une nouvelle version

Depuis le poste de développement, une fois les changements committés :

```bash
deploy/envoyer.sh root@IP_DU_VPS
```

Le script :
1. construit l'archive du commit et l'envoie par SSH ;
2. installe la version dans un nouveau dossier : dépendances, compilation Vite, migrations, caches ;
3. bascule `current` d'un coup ;
4. vérifie `/up`. Si la vérification échoue, la version précédente est remise en ligne automatiquement ;
5. lance `citywork:diagnostic`.

Le site reste accessible pendant tout le déploiement. Pour les migrations longues, ajoutez `--maintenance` lors d'un déploiement manuel : une page de maintenance s'affiche pendant les migrations.

Autres commandes (sur le serveur, en tant que `citywork`) :

```bash
D=/var/www/citywork/bin/deployer.sh
sudo -u citywork -H $D --liste        # versions installées
sudo -u citywork -H $D --retour       # revenir à la version précédente
sudo -u citywork -H $D --recharger    # après une modification du .env
```

Le retour arrière n'annule pas les migrations. Les migrations de CITYWORK ne font qu'ajouter des tables et des colonnes, donc l'ancienne version fonctionne avec la base plus récente.

**Avec un dépôt Git** (GitHub, GitLab…), on peut déployer depuis le serveur, sans le poste de développement :

```bash
sudo -u citywork -H /var/www/citywork/bin/deployer.sh --git git@github.com:organisation/citywork.git --ref main
```

Il faut alors une clé de déploiement en lecture seule pour l'utilisateur `citywork`.

## 4. Sauvegardes et restauration

Chaque nuit à 02:30, `sauvegarder.sh` écrit `/var/backups/citywork/citywork-AAAAMMJJ-HHMM.tar.gz`, qui contient :
- `base.sql.gz`, la base ;
- `storage.tar`, les signatures, les contrats signés, le logo, les justificatifs et les relevés importés (sans les ZIP de Paramètres → Sauvegardes) ;
- `env`, la configuration, avec APP_KEY.

Les archives de plus de 14 jours sont supprimées. Le journal est dans `shared/storage/logs/sauvegardes.log`.

**Copie hors du serveur (fortement conseillée)** : un serveur de sauvegarde accessible en SSH (ou l'espace de stockage de l'hébergeur), puis :

```bash
sudo -u citywork -H bash -c 'ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519 && cat ~/.ssh/id_ed25519.pub'
# ajouter la clé affichée sur le serveur de sauvegarde, puis :
sudo -u citywork -H bash -c 'echo "DISTANT=sauvegarde@serveur:/sauvegardes/citywork/" > ~/.citywork-sauvegarde'
sudo -u citywork -H /var/www/citywork/bin/sauvegarder.sh     # essai
```

**Sauvegardes de l'application** : en plus de ce script, **Paramètres → Sauvegardes** produit des archives ZIP chiffrées (AES-256), automatiques ou manuelles, copiées vers Google Drive, Dropbox, OneDrive, un stockage S3 (OVHcloud…), un serveur SFTP/FTP, un dossier ou un PC. Elles sont dans `shared/storage/app/private/sauvegardes` et se restaurent par `php artisan citywork:restaurer <archive>` (voir le README). Le planificateur doit tourner (cron `schedule:run`, déjà installé).

**Restauration** (par exemple sur un serveur neuf, installé avec `installer-serveur.sh`) :

```bash
cd /tmp && mkdir restauration && tar -xzf /var/backups/citywork/citywork-AAAAMMJJ-HHMM.tar.gz -C restauration
sudo -u citywork -H php /var/www/citywork/current/artisan down
# 1. configuration (APP_KEY d'origine) — garder DB_PASSWORD et REDIS_PASSWORD du nouveau serveur
cp restauration/env /var/www/citywork/shared/.env.sauvegarde   # puis reporter APP_KEY dans .env
# 2. base
gunzip -c restauration/base.sql.gz | sudo -u citywork -H mysql citywork
# 3. fichiers
tar -xf restauration/storage.tar -C /var/www/citywork/shared/storage && chown -R citywork:citywork /var/www/citywork/shared/storage
sudo -u citywork -H /var/www/citywork/bin/deployer.sh --recharger
sudo -u citywork -H php /var/www/citywork/current/artisan up
rm -rf /tmp/restauration
```

Faites un essai de restauration au moins une fois, sur un serveur de test.

## 5. Surveillance et dépannage

| Besoin | Commande ou fichier |
|---|---|
| État général | `sudo -u citywork -H php /var/www/citywork/current/artisan citywork:diagnostic` |
| Erreurs de l'application | `/var/www/citywork/shared/storage/logs/laravel-AAAA-MM-JJ.log` |
| Worker (e-mails) | `supervisorctl status`, `shared/storage/logs/worker.log` |
| Tâches en échec | `php artisan queue:failed`, puis `queue:retry all` |
| Nginx | `/var/log/nginx/citywork.error.log` |
| Santé (supervision externe) | `https://app.citywork.tn/up` (réponse 200) |

Le diagnostic contrôle :
- la configuration de production (debug coupé, clé, HTTPS, caches) ;
- les extensions PHP ;
- les migrations ;
- Redis ;
- les tâches en échec ;
- le planificateur, qui doit s'être exécuté il y a moins de 5 minutes ;
- les e-mails ;
- l'écriture dans le stockage ;
- l'âge de la dernière sauvegarde ;
- les services encore en simulation (paiement en ligne, El Fatoora, SMS, WhatsApp).

Un service gratuit de supervision (UptimeRobot ou équivalent) qui appelle `/up` toutes les 5 minutes prévient en cas de panne.

### Facture électronique (El Fatoora)

- L'installation ajoute `php8.3-soap` (web service TTN). Sur un serveur déjà installé : `sudo apt-get install php8.3-soap && sudo systemctl reload php8.3-fpm`.
- Passage en test puis en production : renseigner dans `shared/.env` `ELFATOORA_MODE`, `ELFATOORA_LOGIN`, `ELFATOORA_PASSWORD` (fournis par TTN) et, si l'ANCE délivre un fichier, le certificat :
  `install -o citywork -g citywork -m 0600 certificat.p12 /var/www/citywork/shared/storage/app/private/elfatoora/` puis `ELFATOORA_CERTIFICAT=elfatoora/certificat.p12` et `ELFATOORA_CERTIFICAT_MOT_DE_PASSE=…`. Puis `php artisan config:cache`.
- Le worker (file `default`) envoie les pièces ; le planificateur lance `citywork:elfatoora` toutes les 5 minutes pour consulter TTN et reprendre les échecs.

## 6. Choix et limites

- **Construction sur le serveur** : `npm ci && npm run build` s'exécute à chaque déploiement, puis `node_modules` est supprimé. Sur un VPS de moins de 2 Go de RAM, l'installation crée 2 Go de swap.
- **OPcache** ne revérifie pas les fichiers (`validate_timestamps=0`). PHP-FPM est rechargé à chaque bascule : c'est le seul droit `sudo` accordé à `citywork`.
- **Fuseau** Africa/Tunis pour PHP et MySQL (+01:00 ; la Tunisie n'a pas d'heure d'été).
- Les scripts ont été écrits et relus pour Ubuntu 24.04, mais **pas encore exécutés sur un vrai VPS**. Faites un premier essai sur un serveur de test ou sur le VPS encore vide.
