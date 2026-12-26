# CITYWORK

Application de gestion et de facturation d'un centre de domiciliation d'entreprises et d'espace de coworking en Tunisie : clients et contrats, bureaux et réservations, courrier, factures en TND (TVA 19 %, timbre fiscal), règlements, rapprochement bancaire, relances et portail client.

> État : **phases 1 à 5** terminées (fondations ; référentiels : formules, clients, contrats et renouvellements, bureaux et réservations, courrier ; facturation : factures d'abonnement, trois modèles, règlements partiels, avoirs, devis et conversion ; documents et exports : PDF, Word, contrat, attestation de domiciliation, état de facturation Excel ; trésorerie : journal de caisse, chèques et traites à encaisser, import et rapprochement du relevé bancaire). Voir [`docs/DECISIONS.md`](docs/DECISIONS.md) et le plan dans [`CLAUDE.md`](CLAUDE.md).

## Pile technique

- Laravel 13, PHP 8.3+, MySQL 8.4, Redis (cache et files d'attente)
- Livewire 3 + Alpine.js + Tailwind CSS 4, Vite
- Fortify (connexion, double authentification), spatie/laravel-permission, spatie/laravel-activitylog
- DomPDF (PDF), PhpWord (Word .docx), Laravel Excel (exports .xlsx)
- Pest, Larastan, Pint

## Installation avec Laragon (Windows)

Prérequis : Laragon avec PHP 8.3, MySQL 8, Redis et Mailpit ; Node 22.

1. **Activer OPcache** (indispensable pour les performances) : dans `C:\laragon\bin\php\php-8.3.x\php.ini`, ajoutez ou décommentez :
   ```ini
   zend_extension=opcache
   opcache.enable=1
   opcache.enable_cli=1
   opcache.revalidate_freq=0   ; en développement : fichiers modifiés pris en compte aussitôt
   ```
2. Démarrer **MySQL** et **Redis** depuis Laragon (Menu → Redis → Start).
3. Créer les bases :
   ```sql
   CREATE DATABASE citywork CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE citywork_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
4. Installer :
   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   npm install
   npm run build
   ```
5. Lancer, dans trois terminaux : `php artisan serve`, `php artisan queue:work` (envoi des e-mails) et `npm run dev` (rechargement à chaud). Puis ouvrir http://localhost:8000.

Les e-mails (invitations, réinitialisations, relances) arrivent dans **Mailpit** : http://127.0.0.1:8025.

### Comptes de démonstration

Mot de passe commun : `citywork2026`

| Rôle | E-mail |
|---|---|
| Administrateur | admin@citywork.tn |
| Accueil | accueil@citywork.tn |
| Comptable | compta@citywork.tn |
| Client (portail, Kairouan Textile) | portail@citywork.tn |

## Installation avec Sail (Docker)

```bash
composer install
cp .env.example .env    # puis DB_HOST=mysql, REDIS_HOST=redis, MAIL_HOST=mailpit
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm install && ./vendor/bin/sail npm run build
```

Pour les tests sous Sail, créez la base `citywork_test` dans le conteneur MySQL.

## Facturation à l'avance

- **Abonnements (bureaux, domiciliation, coworking)** : « Facturer à l'avance » (fiche client, icône calendrier dans la liste des contrats) émet le jour même une seule pièce pour les mois choisis du contrat, avec une ligne par mois au prix mensuel du contrat. Les mois couverts sont enregistrés dans `facture_mois`, dont l'index unique (client, mois) garantit une seule pièce d'abonnement par client et par mois. La facturation mensuelle ignore ces mois. Un mois déjà facturé ou hors du contrat est refusé avec un message qui le nomme. Une annulation (avoir, ou annulation d'un mémoire) libère tous les mois couverts.
- **À la création et au renouvellement** : la case « Facturer maintenant » émet la pièce du premier mois du contrat jusqu'au mois choisi.
- **Salles de réunion** : la case « Facturer maintenant » de la réservation émet la pièce tout de suite, même pour une date future. Le bouton « Facturer » de chaque réservation reste disponible à tout moment.
- La pièce suit le réglage « Mémoire de règlement avant la facture ».
- **Statut des réservations** (salles, et réservations de bureaux sous contrat) :
  - « À facturer » tant qu'aucune facture n'est éditée, avec le badge du mémoire de règlement (MR-…) à côté une fois celui-ci émis ;
  - le badge de la facture (FA-…) seul une fois la facture éditée ;
  - une pièce annulée apparaît grisée et barrée.
- Pour un bureau, le statut porte sur le mois en cours, ou sur le premier mois d'une réservation à venir.
- « Facturer maintenant » est coché d'office pour une salle payante et pour un contrat avec bureau, à la création comme au renouvellement. La case reste décochable.

## Dépenses et fournisseurs

- **Accès** : menu Dépenses, droits « voir » (`depenses.voir`) et « gérer » (`depenses.gerer`), donnés à l'administrateur et au comptable.
- **Dépense** : fournisseur (facultatif), catégorie, HT ou total payé, un ou plusieurs taux de TVA, échéance, justificatifs (photo ou PDF, stockage privé). Paiement total ou partiel ; un petit achat se saisit déjà payé.
- **Récurrentes** : loyer, internet, salaires… préparés chaque nuit (`citywork:depenses`), à confirmer ou corriger.
- **Budgets** mensuels par catégorie, avec alerte de dépassement.
- **Retenues à la source** : case dans la dépense avec la nature (code TEJ) et le taux, opérées au paiement, suivies jusqu'au reversement, attestation PDF.
- **Déclaration TEJ** : contrôle du mois, état Excel et fichier XML conforme au schéma officiel, à déposer sur la plateforme ; rectificatives après un dépôt.
- **Liens** : débits du relevé bancaire, sorties et solde de caisse dans le journal, écritures d'achat dans l'export comptable, onglet « Résultat » de la direction.

## Tableau de bord de direction

- **Accès** : menu Direction, droit « Tableau de bord de direction » (`direction.voir`), donné à l'administrateur seul et accordable à une personne ; « Fixer les objectifs » (`objectifs.gerer`) est un droit séparé.
- **Synthèse** : CA HT du mois et cumulé, comparés à la même date l'an dernier et aux objectifs, projection de fin d'année.
- **Chiffre d'affaires** par activité, par formule et par client ; **revenu récurrent** (nouveaux clients, hausses, baisses, départs, renouvellements) ; **trésorerie** (impayés par ancienneté, délai de paiement, encaissements attendus) ; **occupation et commercial**.
- **Objectifs mensuels** : CA HT, occupation des bureaux, nouveaux clients (bouton Objectifs).
- **Rapport** : PDF, classeur Excel (une feuille par analyse) et envoi par e-mail. L'envoi automatique du rapport du mois écoulé (`citywork:rapport-direction`, le 1er du mois) s'active dans Paramètres → Direction, avec ses destinataires.

## Registre des visiteurs

- **Arrivée** (Visiteurs → Enregistrer une arrivée) : client visité (ou le centre), nom, société, téléphone, motif, pièce d'identité facultative. Un badge du jour est attribué (`V-001`, `V-002`… remis à zéro chaque jour) et s'ouvre en PDF au format carte 86 × 54 mm.
- **Visiteurs annoncés** : le client annonce ses visiteurs depuis son portail (onglet Visiteurs, date et heure, jusqu'à 3 mois à l'avance) ; ils apparaissent « Attendu » dans le registre et l'accueil n'a qu'à cliquer « Arrivé » et compléter la pièce d'identité. Le client ou l'accueil peut annuler une annonce.
- **Avis au client visité** à l'arrivée, sur ses canaux d'avis (e-mail, SMS, WhatsApp, comme pour le courrier), inscrits au journal des envois.
- **Départ** pointé par l'accueil ; chaque nuit (`citywork:visiteurs`, 00 h 30), les annonces non honorées passent « Non venu » et les départs oubliés sont clôturés.
- **Données personnelles** : téléphone et numéro de pièce chiffrés au repos, pièce masquée à l'affichage (`CIN ••••3456`), exclus de l'export ; fiches anonymisées après `CITYWORK_VISITEURS_CONSERVATION_MOIS` mois (12 par défaut).
- **Historique et export Excel** par période (onglet Historique). Tuile « Visiteurs présents » au tableau de bord.
- **Droit** : « Registre des visiteurs » (`visiteurs.gerer`), donné à l'administrateur et à l'accueil.

## Demandes et incidents

- **Création** : par le client depuis son portail (Demandes), ou par l'accueil (Demandes → Nouvelle demande) pour un appel ou un passage au comptoir. Référence `DM-AAAA-NNNN`.
- **Catégories** (bouton Catégories) : chacune a une priorité (basse, normale, haute, urgente) et un délai cible en heures (ex. Internet : urgente, 4 h ; Ménage : normale, 24 h), et éventuellement un service à facturer proposé à la résolution.
- **Cycle** : nouvelle → en cours (prise en charge, attribution) → attente client (réponse du client nécessaire ; le délai ne court plus) → résolue → fermée (confirmée par le client, ou fermée par le centre). Le client peut rouvrir une demande résolue : nouveau délai.
- **Retard** : délai dépassé pour une demande nouvelle ou en cours ; badge rouge, filtre « En retard » et tuile du tableau de bord.
- **Échanges** : réponses au client (e-mail et portail) et notes internes invisibles pour le client. Le centre (ou la personne chargée de la demande) reçoit un e-mail pour une nouvelle demande du portail, un message ou une réouverture.
- **Facturation** : à la résolution, « Facturer une intervention » ajoute un service (quantité, prix modifiable) aux services à facturer du client, sur sa prochaine facture.
- **Satisfaction** : le client note la résolution de 1 à 5 ; note moyenne et délai moyen de résolution sur 90 jours en tête de liste.
- **Droit** : « Demandes et incidents » (`demandes.gerer`), donné à l'administrateur et à l'accueil.

## Double authentification obligatoire (au choix, compte par compte)

- **Facultative par défaut** pour l'administrateur et le comptable (activable depuis Profil). Elle devient **obligatoire** quand l'administrateur coche « Double authentification obligatoire » dans la fiche de l'utilisateur (Paramètres → Utilisateurs). La case n'existe que pour ces deux rôles ; l'accueil et les clients du portail se connectent avec leur mot de passe seul.
- **Délai** : une fois la case cochée, à la première connexion de la personne, un bandeau demande de l'activer sous 7 jours (`CITYWORK_2FA_DELAI_JOURS`). Passé ce délai, seule la page Profil reste accessible (menu masqué, autres pages redirigées, composants refusés) jusqu'à l'activation avec une application d'authentification (Google Authenticator, Microsoft Authenticator…).
- **Pas de désactivation** tant que la case est cochée (bouton masqué, route Fortify refusée). Les codes de secours restent consultables et régénérables.
- **Téléphone et codes de secours perdus** : dans Utilisateurs, l'administrateur choisit « Réinitialiser la double authentification » et confirme avec son mot de passe. L'action est tracée dans le journal d'audit ; la personne doit la réactiver dès sa connexion suivante. Un administrateur ne peut pas réinitialiser son propre compte (il faut un second administrateur, ou les codes de secours).
- La liste des utilisateurs indique l'état de chaque compte concerné (activée, à activer avant le …, compte bloqué).

## Prospects et visites

- **Entrées** : saisie par l'accueil (source : téléphone, visite spontanée, réseaux sociaux, salon…), formulaire public `/demande-de-visite` (lien à mettre sur le site et les réseaux sociaux) et import Excel/CSV (colonnes Nom, Société, E-mail, Téléphone, Formule, Source, Postes, Date souhaitée, Budget, Notes). Un prospect en cours avec le même e-mail ou téléphone n'est pas recréé : la demande s'ajoute à son historique.
- **Formulaire public** : champ piège invisible, délai minimal de saisie, 5 demandes par heure et par adresse IP, consentement obligatoire. Chaque demande crée une tâche « Rappeler » et prévient le centre par e-mail. `CITYWORK_FORMULAIRE_PUBLIC=false` désactive la page.
- **Étapes en colonnes** : Nouveau → Contacté → Visite prévue → Visite faite → Devis envoyé, puis Gagné ou Perdu (motif obligatoire). Les cartes se glissent d'une colonne à l'autre (ou « Déplacer vers » au clavier). Planifier une visite, enregistrer un appel ou envoyer un devis fait avancer le prospect.
- **Visites** : date, heure, durée et conseiller, avec un avertissement en cas de chevauchement. Le prospect reçoit la confirmation avec l'invitation de calendrier (.ics), un rappel la veille (`citywork:visites`, planifiée chaque jour à 10 h, `CITYWORK_RAPPEL_VISITES`) et un e-mail en cas de changement ou d'annulation. Après la visite : compte rendu, ou « Absent » avec une tâche pour reprogrammer. L'agenda de la semaine regroupe les visites et les relances à faire.
- **Devis et conversion** : « Créer le devis » depuis la fiche (formule et date du prospect, numéro DV- habituel). Un devis de prospect ne se convertit pas en facture : à l'acceptation, « Convertir en client » ouvre la fiche client préremplie (coordonnées, formule et période du devis) ; à l'enregistrement le prospect passe « Gagné » et ses devis sont rattachés au client.
- **Conversion** : taux par source (gagnés ÷ (gagnés + perdus)), délai moyen de signature, visites réalisées et absences, sur 3 à 24 mois.
- Droit « Prospects et visites » (`prospects.gerer`) : administrateur et accueil par défaut.

## Sauvegardes (automatiques et manuelles)

**Paramètres → Sauvegardes** (droit « Sauvegardes », administrateur par défaut).

- **Archive** : un ZIP chiffré en **AES-256** par le mot de passe des archives, défini sur la page (10 caractères minimum, gardé chiffré). Il contient la base (`base.sql`, export cohérent par mysqldump), les fichiers déposés (`fichiers/private` et `fichiers/public` : dossiers de domiciliation, courrier numérisé, contrats signés, logo, El Fatoora…), un `manifest.json`, et la clé `APP_KEY` dans `cle-application.txt` (réglable ; sans elle, CIN et matricules restent illisibles après restauration). Le `.env` n'est pas inclus. Chaque archive est relue en entier avec le mot de passe avant d'être validée, et son empreinte SHA-256 est notée.
- **Manuelle** : bouton **Sauvegarder maintenant** (en arrière-plan) ; **Télécharger** pour l'enregistrer sur le PC ; **Renvoyer** aux destinations en échec.
- **Automatique** : chaque jour ou chaque semaine (jour choisi) à l'heure réglée. La commande `citywork:sauvegarder --auto`, lancée par le planificateur toutes les 15 minutes, ne sauvegarde que si l'échéance est passée. `php artisan citywork:sauvegarder` sauvegarde aussitôt.
- **Conservation** : nombre d'archives gardées sur le serveur (14 par défaut), durée des copies distantes (90 jours ; 0 = jamais supprimées).
- **Destinations** (copie après chaque sauvegarde réussie, sans paquet supplémentaire) :
  - **Dossier du serveur / NAS** (disque ou partage réseau monté) ;
  - **SFTP**, **FTP / FTPS** (TLS obligatoire par défaut), par l'extension curl ;
  - **Stockage S3** : Amazon S3, OVHcloud Object Storage, Scaleway, Backblaze B2, Wasabi, MinIO (signature AWS V4, envoi en flux) ;
  - **Google Drive**, **Dropbox**, **OneDrive** : l'administrateur déclare une application chez le fournisseur avec l'URI de redirection affichée, saisit l'identifiant et le secret, puis clique sur **Connecter**. Le jeton obtenu est gardé chiffré. Les envois se font par morceaux ;
  - **PC (récupération automatique)** : un jeton secret, affiché une seule fois, et un script PowerShell à planifier sous Windows (`schtasks`). Le script télécharge la dernière archive (`/sauvegardes/recuperer`, jeton Bearer), vérifie son empreinte SHA-256 et garde les 30 dernières.
- **Tester** vérifie l'accès à une destination. Les échecs s'affichent sur la destination et sur l'archive.
- **Restauration** (sur le serveur seulement) : `php artisan citywork:restaurer storage/app/private/sauvegardes/citywork-AAAAMMJJ-HHMMSS.zip`. Elle demande le mot de passe et une confirmation, met l'application en maintenance, rejoue la base, remet les fichiers en place (les fichiers actuels sont mis de côté dans `storage/app/avant-restauration-…`) et signale si la clé `APP_KEY` de l'archive diffère. Option `--sans-fichiers`.
- **Configuration** : `CITYWORK_MYSQLDUMP` et `CITYWORK_MYSQL` si les outils MySQL ne sont pas dans le PATH (sous Laragon : `C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe`).

## Suppression d'une pièce émise par erreur

- **Qui** : l'administrateur seulement (rôle Admin, pas un droit attribuable). Bouton **Supprimer (erreur)** sur la fiche de la facture ou du mémoire, et **Supprimer l'avoir (erreur)** quand l'avoir est affiché. Il faut ressaisir son mot de passe et taper le mot « erreur » (5 essais par minute).
- **Quoi** : seulement la **dernière pièce de sa série** (factures, mémoires ou avoirs, par année). Son numéro est rendu et sera attribué à la pièce suivante : la numérotation reste sans trou ni doublon. Pour toute autre pièce, l'annulation (avoir, ou annulation du mémoire) reste la seule correction.
- **Refusée** si la pièce a un règlement, a été transmise à El Fatoora (envoyée, validée ou en erreur technique), a fait l'objet d'une relance envoyée, a un paiement en ligne payé ou à vérifier, porte un carnet flex activé ou utilisé, ou s'il s'agit d'un avoir partiel de résiliation. Une facture annulée par un avoir se supprime après l'avoir. La fenêtre de suppression indique la raison du refus.
- **Effets défaits** : les mois d'abonnement, les consommations de services et les réservations de salle redeviennent à facturer, le devis redevient convertible, et les carnets non utilisés sont supprimés. Si l'on supprime un avoir, la facture qu'il annulait redevient à payer et reprend ses mois et ses services, sauf s'ils ont été refacturés entre-temps (refus).
- **Trace** : chaque suppression est inscrite au journal d'audit, avec le numéro, le client et le montant.

## Services (impression, photocopies, nettoyage, pause café…)

Page **Facturation → Services** (onglets Consommations et Catalogue) ; badge « Services à facturer » sur la fiche client.

- **Catalogue** : nom, unité (page, heure, personne, forfait…), prix unitaire HT. Un service consommé ne se supprime pas : on le désactive.
- **Consommations** : l'accueil enregistre au fil de l'eau client, service, date, quantité (prix du catalogue proposé, modifiable). Libellé, unité et prix sont figés à la saisie. Une consommation non facturée se modifie ou se supprime ; une consommation facturée est figée.
- **Facturation** : les consommations en attente (datées au plus tard du jour) sont **ajoutées à la prochaine pièce d'abonnement** du client, une ligne par service (« Impression couleur A4 – du 02/03/2027 au 12/03/2027 », quantités additionnées) ; **Facturer maintenant** émet une pièce avec les seules consommations (type « Services »). TVA 19 % et timbre comme toute pièce ; mémoire de règlement d'abord si le réglage du centre l'active.
- **Annulation** : si la pièce est annulée (avoir ou annulation du mémoire), ses consommations redeviennent à facturer.
- **Droits** : « Consulter les services » (admin, accueil, comptable), « Saisir les consommations » (admin, accueil), « Gérer le catalogue » (admin) ; facturer reste réservé au droit « Facturer ».

## Paramètres

Menu Administration → **Paramètres** (droit « Paramètres ») : une page à onglets, un seul bouton Enregistrer.

| Onglet | Réglages |
|---|---|
| Centre | Identité, informations libres, filiales, signature du représentant |
| Facturation | TVA, droit de timbre, délai de paiement, validité des devis, série des comptes clients, modèle de facture, mémoire de règlement |
| Contrats | Alerte de renouvellement, préavis de résiliation, ville (juridiction), signature électronique (lien, code, essais) |
| Réservations | Horaires des demi-journées, horizon et durée maximale des réservations de salle, règles d'annulation |
| Avis et relances | Avis d'échéance (automatique, jours avant, heure), relances (automatique, intervalle, heure) |
| Trésorerie | Retard des chèques, taux de retenue à la source |
| E-mail et El Fatoora | État du serveur d'envoi et e-mail de test ; état d'El Fatoora (mode, identifiants, certificat) |
| Charte · Modèles de documents · Plan comptable | Pages existantes, reliées par la même barre d'onglets |

Les valeurs sont enregistrées dans `centre.parametres` (JSON) et remplacent celles de `config/citywork.php` pour toute l'application (`App\Support\Parametres`, appliqué au démarrage et avant chaque tâche en file d'attente). Les secrets (SMTP, TTN, certificat) restent dans `.env`.

## Période de location et prorata

Chaque ligne d'abonnement (facture, mémoire de règlement, avis d'échéance) indique la période de location du mois : `Bureau privé – 2027-01 – Période : du 01/01/2027 au 31/01/2027`. Un mois incomplet (contrat qui commence ou finit en cours de mois) est facturé au prorata des jours réels du mois, avec la mention « (prorata 17/31 jours) ». Un renouvellement en cours de mois donne une seule pièce avec une ligne par contrat (ancien prix puis nouveau prix), chacune au prorata.

## Retenue à la source

Mode de règlement « Retenue à la source », à côté d'Espèces, Chèque, Virement, Carte, Traite et Autre.

- **Saisie** (Régler une facture) : choix d'un taux proposé (par défaut 1 ; 1,5 ; 3 ; 10 ; 15 % du TTC hors timbre, et 25 % de la TVA, réglables dans la Fiche du centre) ou « Montant libre » ; le montant est calculé au millime et reste modifiable, plafonné au reste à payer. N° du certificat de retenue facultatif.
- **Certificats** (Trésorerie → Retenues à la source) : retenues sans certificat, bouton « Certificat reçu » (n° et date) ; une retenue saisie avec son n° de certificat est considérée comme reçue. Indicateur sur le tableau de bord.
- **Comptabilité** : journal OD, débit du compte « État, retenues à la source » (4353, réglable sur la page Export comptable), crédit du compte client. Mode à part dans le journal de caisse ; jamais proposé au rapprochement bancaire ni dans les chèques et traites.

## Annulation des réservations (avec ou sans frais)

Salles : « Annuler » dans la liste des réservations ; bureaux : « Annuler » sur une réservation à venir (« Libérer » reste pour une réservation commencée) ; portail : « Mes réservations » (salles) et « Mes réservations de bureau à venir » (accueil du portail).

- **Règle** (Fiche du centre → Annulation des réservations) : gratuite si le préavis est respecté, sinon frais en % du montant HT de référence. Par défaut : salle 24 h, 50 % du montant de la réservation ; bureau 7 jours, 100 % d'un mois du prix du contrat.
- **Accueil** : la fenêtre affiche le montant de référence, la règle et les frais proposés ; « Avec frais » (montant modifiable) ou « Sans frais (offerts) ».
- **Portail** : le client voit les frais qui s'appliqueraient et confirme ; la règle s'applique sans modification. Annulation possible jusqu'au début (salle) ou la veille du début (bureau).
- **Facturation des frais** : une consommation « Frais d'annulation – … » (page Services), ajoutée à la prochaine pièce d'abonnement ou facturée seule.
- **Déjà facturée** : la pièce est annulée (avoir, ou annulation du mémoire) si elle n'a aucun règlement ; sinon l'annulation est refusée (remboursement à traiter à part). Côté accueil, il faut alors le droit « Annuler une facture ».
- **Bureau d'un contrat** : le contrat, pas encore commencé, est annulé avec sa réservation (statut « Annulé ») et n'est plus jamais facturé. Un contrat commencé se résilie à part.
- **Historique** : table `annulations` (règle appliquée, frais, pièces annulées, par le client ou l'accueil) et journal d'audit.

## Droits des utilisateurs

Page **Administration → Utilisateurs**, action **Droits** sur chaque membre du personnel.

- **Rôle + ajustements** : chaque utilisateur reçoit les droits de son rôle (Administrateur, Accueil, Comptable) ; la grille permet d'en **ajouter** ou d'en **retirer** pour lui seul, sans toucher aux autres membres du rôle. Les écarts sont signalés (« Ajouté », « Retiré », badge « Droits ajustés (+n / −n) » dans la liste) et tracés dans le journal d'audit.
- **38 droits** regroupés par rubrique (pilotage ; clients, contrats et formules ; bureaux, salles et courrier ; facturation ; trésorerie et comptabilité ; administration), dont des droits séparés pour les actions sensibles : supprimer un client, signature électronique, gérer les salles, annuler une facture (avoir), gérer les devis, les avis d'échéance, envoyer à El Fatoora, supprimer un règlement, export comptable, logo et charte, modèles de documents, sauvegardes.
- **Revenir aux droits du rôle** efface les ajustements ; un **changement de rôle** aussi.
- **Garde-fous** : on ne retire pas son propre droit de gérer les utilisateurs, et il reste toujours un compte actif qui le possède (ni retrait ni désactivation du dernier). Les comptes du portail client n'ont pas de grille.
- **Technique** : droits ajoutés = permissions directes Spatie ; droits retirés = colonne `users.permissions_retirees`, appliquée par `User::hasPermissionTo` (policies, middleware `permission:`, `@can`, menus). `app/Services/DroitsUtilisateurs.php`.

## Avis d'échéance

Page **Facturation → Avis d'échéance** ; page « Avis d'échéance » dans le portail client.

- **Rôle** : appeler, avant la période, le montant d'un mois d'abonnement (prix mensuel effectif du contrat, TVA 19 %, timbre : le net de la future facture). L'avis n'est **pas une facture** : il ne crée ni facture ni mémoire et ne reçoit pas de règlement ; la pièce du mois est émise ensuite, comme d'habitude.
- **Numérotation** `AE-AAAA-NNNN`, sans trou ni doublon. Un seul avis en cours par client et par mois, seulement pour un mois pas encore facturé.
- **Échéance** : le 1er du mois, ou la date d'émission + 15 jours si le mois a déjà commencé.
- **Émission par lot** : « Émettre les avis » pour un mois au choix, avec envoi par e-mail (PDF joint, RIB et référence à rappeler). Un client sans e-mail est signalé « Sans e-mail ».
- **Automatique** : `php artisan citywork:avis-echeance`, chaque jour à 7 h, émet et envoie les avis du mois suivant à partir de N jours avant le 1er. Activation et délai dans la **Fiche du centre** (par défaut : activé, 10 jours).
- **Suivi** : à envoyer, envoyé, échec, sans e-mail, annulé (avec motif) ; badge de la pièce (MR-… ou FA-…) une fois le mois facturé. PDF et Word aux couleurs du modèle de facture.
- **Rapprochement** : un virement libellé avec le numéro de l'avis (AE-…) est proposé sur la pièce émise pour ce client et ce mois.

## Facture électronique (El Fatoora, TTN)

Page **Facturation → El Fatoora** ; carte « Facture électronique » sur chaque fiche facture.

- **Périmètre** : chaque facture (FA-…) et chaque avoir (AV-…) émis est transmis automatiquement à TTN, jamais un mémoire de règlement (il l'est une fois la facture éditée).
- **XML TEIF 1.8.9** construit à partir des coordonnées figées sur la pièce (`app/Services/ElFatoora/TeifBuilder.php`), contrôlé par le schéma TTN (`resources/elfatoora/`).
- **Signature XAdES** (politique TTN OID 2.16.788.1.2.1.3, RSA-SHA256) :
  - automatique si un certificat `.p12`/`.pfx` est configuré (`ELFATOORA_CERTIFICAT`, `ELFATOORA_CERTIFICAT_MOT_DE_PASSE`) ;
  - sinon la pièce passe « À signer » : télécharger le XML, le signer avec la clé USB (outil TTN), puis **Importer le XML signé** (signature et numéro contrôlés).
- **Statuts** : À compléter (matricule du centre ou identifiant du client invalide, avec lien vers la fiche), À signer, En attente, Envoyée, Validée (référence TTN et QR code), Rejetée, Erreur (nouvel essai automatique). Bouton **Envoyer / Renvoyer à TTN** après correction.
- **Modes** (`ELFATOORA_MODE`) : `simulation` (par défaut ; TTN imité, certificat auto-signé, références commençant par 9, rien n'est transmis), `test`, `production` (web service SOAP `saveEfact` / `consultEfact`, extension PHP `soap` requise).
- **Suivi** : `php artisan citywork:elfatoora` (planifiée toutes les 5 minutes) consulte TTN et reprend les envois ; en simulation, la validation est immédiate.
- **Documents** : une pièce validée porte, sur le PDF et le Word, le QR code et la mention « Copie de la facture électronique enregistrée chez TTN sous la référence : … ».

## Mémoire de règlement avant la facture

Réglé dans **Fiche du centre → Modèle de facture → Mémoire de règlement avant la facture** (activé par défaut ; `CITYWORK_FACTURATION_MEMOIRE=false` change la valeur par défaut).

- **Émission** : abonnements, salles et devis convertis donnent d'abord un **mémoire de règlement** numéroté `MR-AAAA-NNNN`. Il a la même présentation que la facture (trois modèles, PDF, Word) et la mention « Ce mémoire de règlement n'est pas une facture ».
- **Circuit** : le mémoire reçoit les règlements et suit le même circuit qu'une facture impayée : relances (texte adapté), rapprochement bancaire, portail client et impayés du tableau de bord.
- **Édition de la facture** : dès le premier règlement, **Éditer la facture** produit la facture `FA-AAAA-NNNN`.
  - Elle est datée du jour et cite le mémoire (numéro et date).
  - Elle reprend les lignes, les totaux et les règlements du mémoire.
  - Elle est ensuite immuable, comme toute facture.
- **Annulation** : un mémoire sans règlement s'annule sans avoir, avec un motif. Le mois d'abonnement redevient alors facturable.
- **Comptabilité** : l'état de facturation et le journal des ventes (export comptable) ne retiennent que les factures. Les encaissements restent exportés, y compris ceux reçus sur un mémoire.

## Salles de réunion

**Gestion → Salles de réunion** : planning de la semaine par demi-journée ; un clic sur une case libre ouvre la réservation.
- **Réservation** pour un client, ou pour un visiteur « passager » créé à la volée avec un compte 411.
- **Un jour ou plusieurs jours** (« Plusieurs jours » : du … au …, jusqu'à 31 jours) :
  - le même créneau (matin, après-midi ou journée) est réservé chaque jour ;
  - samedi et dimanche sont exclus, sauf si l'on coche « Inclure le samedi et le dimanche » ;
  - si un seul jour est déjà pris, rien n'est réservé et le message liste les jours en conflit ;
  - la période tient sur une seule ligne de la liste, avec **une seule facture** (une ligne par jour payant) ;
  - on peut annuler toute la période ou un seul jour.
- **Facturation** à la réservation, ou en lot (« Facturer les réservations passées »).
- **Gestion des salles** (capacité, équipements, tarifs demi-journée et journée).

Les formules peuvent inclure des demi-journées de salle par mois, déduites automatiquement. Les clients réservent un jour ou une période, et annulent (jusqu'à 24 h avant chaque jour), depuis l'onglet **Salles** du portail. Les horaires et le délai se règlent dans `config/citywork.php` (`salles`).

## Avenants aux contrats

- **Préparer** (fiche du client → carte **Avenants** → Nouvel avenant, ou icône de la liste des contrats) : date d'effet, puis seulement ce qui change : formule, redevance mensuelle, bureau (parmi les bureaux libres sur la nouvelle période), date de fin (prolonger ou raccourcir), **services mensuels** (catalogue ou service libre : parking, casier…) et une clause particulière libre. L'avenant est numéroté (n° 1, 2… de chaque contrat, renouvellements exclus) et reste un brouillon modifiable.
- **Document** : aperçu, PDF et Word, même mise en page que le contrat (parties, articles, signatures). Le texte se modifie dans **Paramètres → Modèles de documents → Avenant au contrat** (champs `{numero}`, `{date_effet}`, `{nouveau_prix_ht}`, `{nouveau_bureau}`, `{nouvelle_fin}`, `{services}`, `{clause}`…). Les clauses doivent être validées par un juriste.
- **Signature** : « Faire signer » envoie un lien personnel comme pour le contrat ; l'avenant **s'applique automatiquement dès la signature**. Signé sur papier : bouton **Valider**. La fenêtre de validation signale les mois déjà facturés après la date d'effet et un bureau devenu indisponible.
- **Effet** : un avenant qui touche la facturation (prix, formule, bureau, services) clôt la période en cours la veille de la date d'effet (état « Modifié par avenant ») et ouvre une nouvelle période liée jusqu'à la fin du contrat. Le mois de la date d'effet est facturé au **prorata** (anciennes conditions puis nouvelles, sur la même facture) ; la réservation du bureau, le dépôt de garantie et l'historique suivent. Une simple prolongation ou une clause modifie le contrat sur place. **Les factures déjà émises ne changent pas** : une régularisation passe par un avoir ou une facture complémentaire.
- **Services mensuels** : facturés chaque mois avec la redevance (ligne « Parking – AAAA-MM – Période… »), au même prorata, et repris au renouvellement (sans majoration).
- **Portail** : le client voit ses avenants envoyés, signés ou appliqués (jamais les brouillons), les télécharge et les signe ; les demandes de modification passent par **Demandes**.

## Résiliation et dépôt de garantie

- **Dépôt de garantie** : chaque formule indique un nombre de mois de caution (« Dépôt de garantie (mois) », 2 pour les bureaux privés dans la démo). À la création du contrat, la caution demandée vaut ce nombre de mois × le prix mensuel HT. Le montant reste modifiable sur la fiche du client (carte **Dépôt de garantie**). Il s'encaisse en une ou plusieurs fois (espèces, chèque, virement, carte) et suit le contrat renouvelé. La liste se trouve dans **Trésorerie → Dépôts de garantie** (à encaisser, détenus, à restituer, soldés).
- **Résilier** (fiche client ou liste des contrats) : la date de sortie proposée est la demande + le préavis (réglage **Paramètres → Contrats**), et elle reste modifiable. Une fenêtre montre les effets sur la facturation avant de confirmer :
  - le contrat prend fin à la sortie et le bureau est libéré ;
  - le dernier mois est facturé au prorata ;
  - une pièce non réglée qui dépasse la sortie est annulée (avoir ou mémoire annulé), puis les mois jusqu'à la sortie sont refacturés ;
  - une facture déjà réglée reçoit un **avoir partiel** pour la période après la sortie. Le trop-perçu est rendu au solde de la caution.
- **Contrat de résiliation** : dès que le contrat est résilié, le document « Contrat de résiliation » s'ajoute automatiquement aux documents du contrat (menu **Documents** et onglet à côté du contrat et de l'attestation), en aperçu, PDF et Word, avec un bloc de signatures du centre et du client. Il reprend les parties, le contrat résilié, l'initiative (client ou centre), la date de la demande, le motif, la date d'effet, le préavis et les obligations de sortie (transfert du siège pour une domiciliation, restitution du bureau pour une location). Le client le télécharge sur son portail. Son texte se modifie dans **Paramètres → Modèles de documents**.
- **Solder et restituer** (une fois la sortie passée) : la caution règle d'abord les factures impayées, avec un règlement « Dépôt de garantie ». Elle règle ensuite les frais de remise en état, facturés comme un service. Le reste et les trop-perçus sont remboursés au client. Un **reçu de restitution** en PDF est produit.
- **Portail** : le client demande la résiliation à une date qui respecte le préavis. Le centre valide la demande (et la résiliation se fait) ou la refuse avec un motif visible par le client. Le client voit aussi l'état de sa caution.
- **Comptabilité** : la caution reçue est au crédit du compte 165 (Dépôts et cautionnements reçus) et le remboursement au débit. Une imputation sur facture passe en OD (165 → 411).

## Dossier de domiciliation

- **Pièces demandées** : la liste se règle dans **Paramètres → Dossier**. Pour chaque pièce : demandée aux personnes morales, aux personnes physiques ou à tous ; obligatoire ou facultative ; durée de validité en mois à compter de la délivrance. Par défaut : statuts, extrait RNE (3 mois), carte d'identification fiscale, pièce d'identité du gérant, PV de nomination et annonce au JORT (facultatifs), patente pour une personne physique. Le type de client (morale ou physique) se choisit sur la fiche client.
- **Fiche client** (carte **Dossier de domiciliation**) : avancement des pièces obligatoires et état de chaque pièce (manquante, à valider, refusée, validée, expire bientôt, expirée). Une pièce déposée par le centre est validée d'office ; une pièce déposée par le client est validée ou refusée avec un motif. La date de validité est proposée d'après la date de délivrance. Une pièce validée n'est jamais supprimée : on la remplace, et l'historique reste au dossier.
- **Portail** (onglet **Mon dossier**) : le client dépose ses pièces (PDF ou image, 10 Mo au plus), voit les refus et peut retirer une pièce qui attend encore la vérification.
- **Attestation de domiciliation** : elle n'est disponible que si toutes les pièces obligatoires sont validées et encore valides. Sinon, le menu Documents l'affiche grisée et le portail renvoie le client vers **Mon dossier**.
- **Relances** : le bouton **Relancer le client** envoie un e-mail qui liste les pièces manquantes, refusées ou à renouveler. La relance quotidienne automatique (`citywork:dossiers`, à l'heure des relances) s'active dans Paramètres, avec un délai minimal entre deux relances.
- **Suivi** : la page **Gestion → Dossiers** propose quatre vues (pièces à valider, dossiers incomplets, pièces à renouveler, dossiers complets), et une tuile « Dossiers incomplets » s'affiche au tableau de bord.
- **Fichiers** : ils sont dans `storage/app/private/dossiers` (**à inclure dans les sauvegardes**). Ils ne sont servis qu'aux personnes autorisées, et chaque consultation est tracée dans le journal d'audit. Le droit « Gérer les dossiers de domiciliation » est donné à l'administrateur et à l'accueil.

## Courrier numérisé et avis SMS / WhatsApp

- **Préférences d'avis** (fiche client, carte **Avis de courrier**, ou portail **Courrier**) : e-mail, SMS et/ou WhatsApp, numéro mobile (8 chiffres tunisiens ou format international, enregistré en +216…), **accord du client** obligatoire pour les SMS et WhatsApp (daté), et **numérisation d'office** ou à la demande.
- **Réception** (Gestion → Courrier) : l'avis part sur les canaux du client. Un scan (PDF ou images, plusieurs pages) peut être joint dès la réception : l'avis devient « scan disponible » avec le lien du portail. Pour un client en numérisation d'office, chaque pli arrive « À numériser ».
- **Numérisation à la demande** : le client clique **Demander la numérisation** sur le portail ; l'accueil retrouve le pli dans le filtre **À numériser** et **joint le scan** (contenu du pli ou enveloppe seulement). Un scan peut être retiré tant que la numérisation n'est pas facturée.
- **Facturation** : si la formule du contrat coche **Numérisation du courrier incluse**, rien n'est facturé. Sinon, chaque pli numérisé crée une consommation du service **Numérisation de courrier** (2,000 TND HT par défaut, prix réglable dans Services), ajoutée à la prochaine facture.
- **Connecteurs** (`.env`) : `CITYWORK_SMS_DRIVER` = `simulation` (défaut), `twilio` ou `http` (passerelle SMS d'un opérateur : URL, méthode, jeton, noms des champs) ; `CITYWORK_WHATSAPP_DRIVER` = `simulation`, `meta` (WhatsApp Cloud API : jeton, identifiant du numéro, **modèle de message approuvé par Meta** avec un paramètre texte) ou `twilio`. En simulation, rien n'est envoyé : le message est seulement inscrit au journal. L'état des connecteurs s'affiche dans **Paramètres → E-mail et El Fatoora**.
- **Journal des envois** (Courrier → Journal des envois) : chaque avis (e-mail, SMS, WhatsApp) avec le destinataire, le texte, le résultat (envoyé, simulé, échec avec l'erreur du fournisseur) et un bouton **Renvoyer** pour les échecs. Les SMS et WhatsApp partent par la file d'attente : **le worker doit tourner** (`php artisan queue:work`).
- **Fichiers** : `storage/app/private/courrier` (**à inclure dans les sauvegardes**), servis seulement au personnel du courrier et au client concerné.

## Paiement en ligne

- **Activation** : **Paramètres → Trésorerie → Paiement en ligne** (désactivé par défaut), avec le lien dans les e-mails et la validité du lien (30 jours par défaut).
- **Ce qui se paie** : le reste à payer d'une facture ou d'un mémoire de règlement, et le montant d'un avis d'échéance. Pas de paiement partiel en ligne. Un avis sans pièce devient un mémoire (ou une facture, selon le réglage de facturation) **au moment où le paiement est confirmé** ; s'il a déjà sa pièce, c'est la pièce qui est payée.
- **Où** : bouton **Payer en ligne** sur le portail (Factures et Avis d'échéance) ; **lien sécurisé sans connexion** dans les e-mails d'avis d'échéance et de relance ; bouton **Lien de paiement** (copie) sur la fiche facture, à envoyer par WhatsApp ou e-mail.
- **Confirmation** : le paiement n'est enregistré qu'après **vérification auprès du prestataire** (au retour du client, à la notification du prestataire, et toutes les 15 minutes par `citywork:paiements` pour les paiements restés en attente ; abandon après 2 jours). Un règlement **Paiement en ligne** est alors créé une seule fois et le statut de la facture se met à jour. Un montant encaissé différent ou un trop-perçu (pièce réglée entre-temps) passe en **À vérifier**, à rembourser chez le prestataire.
- **Suivi** : **Trésorerie → Paiements en ligne** (encaissé et frais du mois, en attente, à vérifier, bouton **Vérifier**). Un règlement en ligne ne se supprime pas : rembourser chez le prestataire puis émettre un avoir.
- **Prestataires** (`.env`) : `CITYWORK_PAIEMENT_DRIVER` = `simulation` (page de paiement fictive), `konnect` (`KONNECT_API_KEY`, `KONNECT_WALLET_ID`), `flouci` (`FLOUCI_PUBLIC_KEY`, `FLOUCI_PRIVATE_KEY`) ou `clictopay` (`CLICTOPAY_USER`, `CLICTOPAY_PASSWORD`). URL de notification à déclarer si le prestataire le demande : `https://<domaine>/paiement/webhook/<prestataire>`.
- **Frais** : à la charge du centre, estimés par `CITYWORK_PAIEMENT_FRAIS_POURCENT` (centièmes de %) et `CITYWORK_PAIEMENT_FRAIS_FIXE` (millimes). **Export comptable** : règlement en ligne au débit du compte **5118** (paiements en ligne à recevoir), frais au débit du **627** ; le virement du prestataire vers la banque solde le 5118.

## Coworking flex (carnets de journées)

- **Modèles** : **Coworking flex → Modèles** (droit « Gérer les carnets flex ») : nombre de journées, demi-journées de salle de réunion offertes, prix HT, validité en mois. Deux modèles de départ : 10 journées (250 TND HT, 3 mois) et 20 journées + 4 demi-journées de salle (450 TND HT, 6 mois). Contenu et prix sont figés sur chaque carnet vendu.
- **Vente** : bouton **Vendre un carnet** (droit de facturation). La pièce (facture ou mémoire, selon le réglage du centre) est émise tout de suite ; le carnet **s'active au paiement** (saisie, rapprochement ou paiement en ligne), ou tout de suite avec « Activer dès maintenant ». Un carnet **offert** (geste commercial) n'a pas de pièce. Validité : N mois à compter de l'activation ; **Prolonger** reste possible.
- **Passages** : onglet **Journée** : l'accueil pointe l'arrivée d'un client (une journée décomptée) ou réserve une date ; le client réserve aussi ses journées sur le portail (**Flex**) et peut les annuler tant qu'il n'est pas arrivé. Une seule journée par client et par jour ; capacité réglable (**Paramètres → Réservations → Coworking flex**, 0 = sans limite). Le carnet qui expire le premier est consommé en premier.
- **Salles** : les demi-journées de salle du carnet s'appliquent automatiquement aux réservations de salle du client, après celles incluses dans sa formule ; elles reviennent au carnet si la réservation est annulée.
- **Annulation** : un avoir ou l'annulation du mémoire annule le carnet et libère ses journées réservées à venir.
- **Rappel** : `citywork:carnets` (chaque jour) prévient par e-mail le client dont le carnet expire dans 15 jours (réglable) avec un solde.

## Signature électronique des contrats

**Contrats → menu Documents → Envoyer pour signature** (aussi depuis la fiche client).
- Le client reçoit un **lien personnel valable 14 jours**, sans compte. Le contrat apparaît aussi sur son portail.
- Il lit le contrat, coche l'acceptation, confirme son adresse avec un **code à 6 chiffres** reçu par e-mail (valable 10 min, 5 essais), puis trace sa signature ou saisit son nom.
- La **signature du représentant**, enregistrée dans **Fiche du centre**, est apposée automatiquement.
- Le PDF scellé (contrat signé + certificat : empreintes SHA-256, horodatage, IP, journal) est envoyé au client, avec copie au centre. Il est ensuite téléchargeable depuis le menu Documents et le portail.
- **Suivi seulement** : l'état (envoyé, signé, expiré) s'affiche dans la liste des contrats. On peut renvoyer un lien (l'ancien ne fonctionne plus) ou annuler. La facturation n'est pas bloquée.

Les fichiers (signatures, PDF signés) sont dans `storage/app/private/signatures` : **à inclure dans les sauvegardes**. Les délais se règlent dans `config/citywork.php` (`signature`). Il s'agit d'une signature électronique simple, dont la valeur probante doit être validée par un juriste.

## Export comptable

**Trésorerie → Export comptable** (admin et comptable) : écritures en partie double de la période. Elles couvrent les factures, les avoirs, les règlements et l'encaissement des chèques et des traites. La page vérifie l'équilibre, affiche la balance, et télécharge les écritures en **Excel** (feuilles Écritures et Balance) ou en **CSV** (`;`, virgule décimale), à importer dans le logiciel du cabinet.

Le menu « Logiciel comptable » produit aussi :
- un fichier **Sage 100** au format FEC, à importer avec le modèle FEC de Sage ;
- un fichier **Ciel Compta** `XIMPORT.TXT`, par Fichier → Importer → Écritures.

Les comptes (plan tunisien : 706, 4367, 4371, 532, 54, 5111, 4131 ; achats 6xx, 4366, 401, 403, 432 ; clients 411NNN, fournisseurs 401NNN) et les codes journaux (VT, AC, BQ, CA) se règlent dans « Comptes et journaux ».

## Logo et charte

**Paramètres → Logo et charte** (admin) :
- **Logo** : téléverser le logo (SVG idéal, sinon PNG haute définition), plus une version pour fond sombre en option. Un fond blanc uni est rendu transparent automatiquement.
- **Charte** : « Proposer depuis le logo » calcule une charte (primaire, secondaire, accent) avec ses nuances et ses contrôles de contraste. On applique ensuite la charte, ou on revient à la charte d'origine.

Le logo et les couleurs s'appliquent :
- à l'interface et au portail ;
- aux graphiques ;
- aux PDF et aux documents Word ;
- aux e-mails.

Le logo officiel est fourni dans `resources/brand/` ; les données de démonstration le chargent avec sa charte (`CharteSeeder`).

## Envoi des e-mails (production)

Invitations au portail, avis de courrier et relances partent par le **serveur SMTP de l'hébergeur du domaine**. En local, ils restent capturés par Mailpit.

1. Copier `.env.production.example` en `.env` sur le VPS. Compléter le bloc `MAIL_*` avec les valeurs fournies par l'hébergeur (rubrique « E-mail » de l'espace client) :

   | Variable | Exemple | Remarque |
   |---|---|---|
   | `MAIL_HOST` | `mail.citywork.tn` | serveur sortant (SMTP) |
   | `MAIL_PORT` / `MAIL_SCHEME` | `465` / `smtps` | ou `587` / `smtp` (STARTTLS) |
   | `MAIL_USERNAME` / `MAIL_PASSWORD` | `contact@citywork.tn` / … | identifiants de la boîte d'envoi |
   | `MAIL_FROM_ADDRESS` | `contact@citywork.tn` | même boîte, ou un alias autorisé |

2. `php artisan config:cache`, puis redémarrer le worker de file d'attente (`php artisan queue:restart`).
3. Vérifier l'envoi :
   - en ligne de commande : `php artisan citywork:mail-test vous@citywork.tn` ;
   - ou dans **Paramètres → Fiche du centre → Envoi des e-mails → Envoyer un e-mail de test**.

   L'e-mail de test part immédiatement, sans file d'attente. Si le serveur refuse l'envoi, son message d'erreur s'affiche.
4. **Délivrabilité** : les relances ne doivent pas tomber en indésirables. Pour cela, vérifier dans la zone DNS de `citywork.tn` :
   - un enregistrement **SPF** qui autorise le serveur de l'hébergeur ;
   - la signature **DKIM** activée chez l'hébergeur ;
   - un enregistrement **DMARC** (au minimum `v=DMARC1; p=none; rua=mailto:…`).

Les réponses des clients aux relances arrivent à l'e-mail du centre (fiche du centre), indiqué en adresse de réponse.

## Modèles de documents

**Administration → Modèles de documents** (administrateurs) : les textes du contrat de domiciliation, du contrat de location d'espace de travail et de l'attestation de domiciliation.
- **Contrat** : un titre et des articles à modifier, ajouter, supprimer ou réordonner. L'attestation est un texte libre.
- **Saisie** :
  - champs du contrat entre accolades (`{client}`, `{prix_ht}`, `{bureau}`…) ;
  - texte conditionnel : `[si bureau]…[sinon]…[/si]` ;
  - mise en forme : `**gras**`, `*italique*`, listes en « - ».
  La barre d'outils insère ces marques, et les erreurs (champ inconnu, condition non fermée…) sont signalées en direct.
- **Aperçu** sur un vrai contrat, fidèle au PDF et au fichier Word.
- **Versions** : chaque enregistrement crée une version (auteur, date, note). On peut comparer une ancienne version avec celle en vigueur, la restaurer, ou revenir au texte d'origine.
- Les contrats déjà envoyés pour signature gardent le texte de leur époque.

Toute modification des clauses doit être validée par un juriste.

## Déploiement en production (VPS)

Le guide complet est dans **[docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md)**. Les scripts sont dans `deploy/` (Ubuntu 24.04, Nginx, PHP-FPM, MySQL, Redis, Supervisor, Let's Encrypt).

- **Installation** (une fois, en root) : `deploy/installer-serveur.sh --domaine … --archive …`.
- **Initialisation** : `php artisan citywork:installer` crée les rôles, la charte et le premier administrateur.
- **Mise en ligne d'une version** depuis le poste : `deploy/envoyer.sh root@IP`. Le site reste accessible pendant la mise en ligne, et la version précédente est rétablie automatiquement si le contrôle de santé échoue.
- **Contrôle** : `php artisan citywork:diagnostic` (configuration, base, Redis, worker, planificateur, e-mails, stockage, sauvegardes).
- **Sauvegardes** quotidiennes (base, fichiers, `.env`) gardées 14 jours, avec une copie distante en option.

## Commandes utiles

| Commande | Rôle |
|---|---|
| `composer test` | Tests Pest (base MySQL `citywork_test`) |
| `composer lint` | Vérification du style (Pint) |
| `composer stan` | Analyse statique (Larastan, niveau 6) |
| `composer qa` | Les trois à la suite |
| `vendor/bin/pint` | Corrige le style |
| `php artisan migrate:fresh --seed` | Réinitialise la base de développement avec les données de démonstration |
| `php artisan db:seed --class=RolesAndPermissionsSeeder` | Resynchronise rôles et permissions |
| `php artisan citywork:mail-test [adresse]` | Affiche la configuration SMTP et envoie un e-mail de test |
| `php artisan citywork:relances [--dry-run]` | Relances automatiques des factures en retard (planifiée chaque jour si `CITYWORK_RELANCES_AUTO=true`) |
| `php artisan citywork:visites` | Rappel par e-mail, la veille, des visites des locaux prévues le lendemain (planifiée chaque jour) |
| `php artisan citywork:tej` | Prépare le fichier TEJ du mois écoulé et prévient les gestionnaires (planifiée chaque jour à 6 h) |
| `php artisan citywork:depenses` | Prépare les dépenses récurrentes du mois, à confirmer (planifiée chaque nuit) |
| `php artisan citywork:carnets` | Rappel aux clients dont un carnet flex expire bientôt avec un solde (planifiée chaque jour) |

En production (VPS) : un worker `php artisan queue:work redis` (supervisor, envoie invitations, courrier et relances), le cron `* * * * * php artisan schedule:run` (relances automatiques) et `php artisan optimize` après chaque déploiement.

## Architecture

```
app/
  Actions/            Actions métier (Fortify, invitation des utilisateurs…)
  Casts/MoneyCast     Montants en millimes <-> App\Support\Money
  Enums/              Role, Permission (matrice des droits dans Role::permissions())
  Http/Controllers/   DocumentController (téléchargements PDF et Word)
  Http/Middleware/    staff, client, compte actif
  Exports/            EtatFacturationExport, JournalCaisseExport, EffetsExport ;
                      Feuilles/ (feuille Excel commune : en-tête, formats, totaux)
  Livewire/           Pages (Dashboard, Clients, Contrats, Formules, Bureaux, Courrier, Factures, Devis,
                      Tresorerie/ (journal, chèques et traites), Rapprochement/ (import, relevé), Relances/, Audit/,
                      Portal/ (accueil, factures, devis du client), Centre, Users…)
    Forms/            Formulaires Livewire (validation + enregistrement)
    Concerns/         Comportements partagés (tri sécurisé)
  Jobs/EnvoyerRelance Envoi d'une relance en file d'attente (statut envoyée / échec)
  Mail/RelanceMail    E-mail de relance, facture PDF jointe
  Console/Commands/   citywork:relances
  Models/Scopes/      PortailScope : un compte client ne voit que les données de son client
  Models/             User, Centre (ligne unique), Filiale, Formule, Client, Contrat, Bureau, Occupation, Courrier,
                      Facture (+ lignes, immuable), Devis (+ lignes), Reglement, Avoir, ReleveImporte, ReleveLigne, Relance
  Services/           Reservations (sans chevauchement, verrouillage), ComptesClients (série 411),
                      Numerotation (FA-/DV-/AV-AAAA-NNNN, sans trou ni doublon), EtatFacturation,
                      Documents/ (PdfRenderer, WordPiece, WordActe, WordWriter), Tresorerie (journal, effets),
                      Rapprochement/ (LecteurReleve : .xlsx/.xls/.csv/collage ; Rapprochement : score, validation),
                      Relances (niveaux, textes, envoi, automatique), TableauDeBord (séries des graphiques)
  Actions/            CreerClient, SupprimerClient, RenouvelerContrat, ModifierContrat, EnregistrerCourrier…
    Facturation/      EmettreFacture, FacturerAbonnements, EnregistrerReglement, SupprimerReglement,
                      EmettreAvoir, CreerDevis, ConvertirDevis, SupprimerDevis
  Policies/           Autorisations par modèle
  Support/            Money, Totaux (TVA, timbre, net), Documents (pièces), Actes (contrat, attestation), Fmt, Navigation
config/citywork.php   TVA, timbre, échéances, préfixe 411…
lang/fr/              Tous les textes de l'interface
resources/views/
  components/ui/      Design system (bouton, carte, badge, tiroir, modale, tableau, KPI…)
  components/layouts/ app (back-office), guest (connexion), portal (client)
  documents/piece     Facture, devis et avoir (modèles Classique, Moderne, Sobre)
  documents/actes/    Contrat et attestation de domiciliation : textes modifiables (à faire valider par un juriste)
  documents/pdf       Enveloppe DomPDF (police DejaVu Sans, marges A4)
docs/
  DECISIONS.md        Choix techniques et hypothèses
  prototype/          Prototype HTML de référence
  screens/            Captures des pages clés
tests/fixtures/       Relevé bancaire d'exemple (.xlsx et .csv) pour les tests du rapprochement
```

### Règles transverses

- **Montants** : entiers en millimes, jamais de flottant. Arrondi au millime demi-supérieur.
- **Numérotation** : table `document_sequences` verrouillée ligne par ligne dans la transaction d'émission.
- **Factures émises immuables** : seules les colonnes de suivi (statut, montant réglé) changent ; une correction passe par un avoir.
- **Autorisations** : middleware de route + policy dans chaque composant. Portail client : scope global + policies (une donnée d'un autre client est introuvable).
- **Audit** : connexions, invitations, rôles, paramètres, factures, devis, règlements, encaissements rapprochés, imports de relevés, exports et téléchargements de documents sont tracés dans `activity_log`.
- **Documents** : l'aperçu à l'écran, l'impression, le PDF et le Word partagent les mêmes données (`App\Support\Documents`, `App\Support\Actes`) ; les textes du contrat et de l'attestation se modifient dans `resources/views/documents/actes/`.
- **Données affichées** en français : dates `jj/mm/aaaa`, montants `1 234,567 TND`, fuseau Africa/Tunis.
