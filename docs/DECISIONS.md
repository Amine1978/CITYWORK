# CITYWORK — Journal des décisions

Ce fichier recense les choix techniques et les hypothèses retenues, phase par phase.

---

## Phase 1 — Fondations (22/12/2026)

### Réponses obtenues avant de démarrer

| Question | Réponse |
|---|---|
| Environnement de développement | **Laragon** (PHP 8.3, MySQL 8.4, Redis, Mailpit). Les fichiers **Sail/Docker** sont livrés quand même (`compose.yaml`). |
| Hébergement cible | **VPS** : Redis, worker de file d'attente et cron disponibles. |
| Rythme | **Phase par phase**, avec validation avant la suivante. |
| Éléments fournis | Le **prototype HTML** (`docs/prototype/citywork.html`). Pas de logo ni de relevé bancaire réel. |

### Hypothèses (à confirmer plus tard)

- **Logo** : logo texte provisoire (pictogramme ambre + « CITYWORK »), en attendant la charte définitive.
- **E-mails** : Mailpit en local (`127.0.0.1:1025`, interface sur `http://127.0.0.1:8025`). Le serveur SMTP de production sera à renseigner.
- **Comptes clients** : série 411 uniquement.
- **Reportés** : réservation des salles de réunion à l'heure et signature électronique des contrats (cf. §12 du cahier des charges).
- **Relevé bancaire** : un relevé fictif au format décrit sera créé en phase 5 pour les tests.

### Versions

- **Laravel 13** (dernière version stable), **PHP 8.3**.
- **Livewire 3.8** (et non Livewire 4, pourtant disponible) pour respecter le cahier des charges. Livewire 3.8 prend en charge Laravel 13. Une migration vers Livewire 4 reste simple si on le souhaite.
- **Pest 4** (Pest 5 exige PHP 8.4), **Larastan 3** au **niveau 6**, **Pint** (préréglage Laravel).
- **Tailwind CSS 4** (configuration CSS-first dans `resources/css/app.css`) et **Vite 8**.

### Authentification

- **Fortify sans Breeze** : Breeze n'est plus maintenu depuis Laravel 12. Fortify fournit la logique (connexion, mot de passe oublié, vérification d'e-mail, double authentification). Les écrans sont écrits en Blade avec notre design system.
- **Pas d'inscription libre** : les comptes du personnel sont créés **par invitation** (page Utilisateurs). La personne invitée reçoit un lien valable **7 jours** (broker `invitations`, table `user_invitation_tokens` séparée des réinitialisations de mot de passe). Choisir son mot de passe vérifie aussi son adresse e-mail.
- **Double authentification** (TOTP) proposée aux rôles **admin** et **comptable**, optionnelle. Activer, désactiver ou régénérer les codes demande de confirmer le mot de passe (pendant 3 h).
- **Comptes désactivables** (`is_active`) : un compte désactivé ne peut plus se connecter, et une session ouverte est fermée à la requête suivante. On ne peut ni se désactiver soi-même ni retirer le dernier administrateur actif.
- **Limitation** : 5 tentatives de connexion par minute (par e-mail et IP).
- Les **mots de passe** doivent compter au moins 10 caractères, avec des lettres et des chiffres.

### Rôles et permissions

- `spatie/laravel-permission`. Les noms sont centralisés dans deux énumérations : `App\Enums\Role` et `App\Enums\Permission`. La matrice des droits se trouve dans `Role::permissions()`. Le seeder `RolesAndPermissionsSeeder` est idempotent : on le relance après chaque ajout de permission.
- L'administrateur reçoit **explicitement** toutes les permissions, sauf `portail.acces`. Il n'y a pas de `Gate::before` : ainsi un administrateur n'accède jamais « par accident » aux pages du portail, qui sont filtrées par client.
- Deux middlewares : `staff` (back-office) et `client` (portail). Un client qui ouvre le back-office est renvoyé vers son portail, et inversement.
- Les **policies** (`CentrePolicy`, `UserPolicy`) sont vérifiées dans chaque composant Livewire (`mount` et actions), en plus des middlewares de route.

### Règles transverses mises en place dès maintenant

- **Montants** : objet valeur `App\Support\Money` (entier en **millimes**) et cast `App\Casts\MoneyCast`. Le cast **refuse les flottants**. Les arrondis sont faits « au demi supérieur » en arithmétique entière (`Money::roundHalfUp`), sans aucun `float`. Les pourcentages sont exprimés en centièmes de pour cent (`1900` = 19 %).
- **Constantes fiscales** dans `config/citywork.php` : TVA 19 %, timbre 1,000 TND, échéance 15 jours, validité des devis 30 jours, préfixe 411.
- **Formats** : `App\Support\Fmt` gère les dates `jj/mm/aaaa` et les montants `1 234,567 TND`, avec une espace fine insécable pour les milliers. Directives Blade `@money()` et `@date()`.
- **Fuseau** `Africa/Tunis`, **langue** `fr`, dates immuables (`CarbonImmutable`).
- **Traductions** : tous les textes de l'interface sont dans `lang/fr/*.php`, y compris les messages de validation traduits en entier.
- **Validation** : en Livewire, les **objets Form** (`App\Livewire\Forms\*`) jouent le rôle des Form Requests (règles, libellés, enregistrement transactionnel). Les Form Requests classiques serviront pour les contrôleurs HTTP (exports, PDF…).
- **Garde-fous Eloquent** (hors production) : chargement paresseux interdit, pour détecter les requêtes N+1, et attributs non remplissables signalés. `preventAccessingMissingAttributes` n'est pas activé : il gênait les modèles fraîchement créés par les factories.
- **Tri des tableaux** : le trait `WithSorting` n'accepte que des colonnes en liste blanche, même si l'URL est modifiée à la main.
- **Journal d'audit** (`spatie/laravel-activitylog`) : connexions réussies ou échouées, déconnexions, invitations, changements de rôle, activation et désactivation des comptes, double authentification, modifications de la fiche du centre. L'écran de consultation est prévu en phase 6.
- **Commandes destructrices** (`migrate:fresh`, `db:wipe`…) interdites en production (`DB::prohibitDestructiveCommands`).

### Fiche du centre

- Table `centre` **à une seule ligne**, lue via `Centre::current()`. Elle est mémorisée le temps d'une requête (`once()`), sans cache Redis : Laravel 13 refuse de désérialiser des modèles depuis le cache.
- Elle contient les informations libres clé/valeur (JSON `infos`), le modèle de facture par défaut (classique, moderne ou sobre) et le délai de retard des chèques (10 jours par défaut).
- Les **filiales** ont leur propre table (`filiales`), triées par position.

### Design system

- La palette du cahier des charges est déclinée en nuances Tailwind : `primary` (turquoise #0E7C7B), `night` (bleu nuit #1F3A5F), `amber` (#F5A524), fond `canvas` #F4F7F6 et encre #16252B.
- **Polices auto-hébergées** via `@fontsource-variable` (Bricolage Grotesque pour les titres, Inter pour le texte). Elles sont regroupées par Vite et aucun CDN n'est appelé.
- **Mode sombre complet**, au choix : système, clair ou sombre. Le choix est mémorisé dans le navigateur et appliqué avant l'affichage, pour éviter un flash.
- **Composants Blade** (`resources/views/components/ui`) : bouton, carte, badge de statut, champ, saisie, liste déroulante, case à cocher, tiroir, fenêtre modale, menu déroulant, tableau avec en-têtes triables, tuile KPI avec mini-courbe, état vide illustré, squelette de chargement, notifications (toasts).
- **Mise en page** : barre latérale repliable (état mémorisé), menu hors-écran sur mobile et tablette, en-tête avec recherche globale et **palette de commandes Ctrl+K**. Les modules ajouteront leurs résultats de recherche dans `CommandPalette::results()`.
- **Accessibilité** : lien d'évitement, `aria-current`, `aria-sort`, `aria-invalid` relié aux messages d'erreur, focus visible, piège à focus dans les tiroirs et modales, `prefers-reduced-motion` respecté. Les contrastes sont vérifiés : turquoise sur blanc ≈ 5:1 ; l'ambre n'est jamais utilisé pour du texte blanc.
- **Impression** : classes `no-print` et `print-full`. La barre latérale et l'en-tête ne s'impriment pas.
- Le **menu** (`App\Support\Navigation`) n'affiche une entrée que si sa route existe et si l'utilisateur a la permission. Les modules des phases suivantes y sont déjà déclarés.

### Environnement local et performances

- **OPcache est désactivé** dans le `php.ini` de Laragon. Sans lui, chaque requête prend 1 à 2 s ; avec lui, 60 à 120 ms. Il faut l'activer (voir le README), ce qui est indispensable pour respecter la cible des 200 ms.
- **Composer sous Windows** : le téléchargement et l'extraction de `phpstan/phpstan` (35 Mo, une archive phar) se bloquaient, probablement à cause de l'antivirus. Le paquet a été installé à la main dans `vendor/` et enregistré auprès de Composer. Les scripts Composer appellent donc PHPStan par `vendor/phpstan/phpstan/phpstan`. En CI (Linux), l'installation est normale.
- Les **tests** tournent sur une vraie base MySQL (`citywork_test`), et non sur SQLite. Il le faut pour tester plus tard les verrous de numérotation (`lockForUpdate`).

### Qualité à la fin de la phase 1

- **Pest : 69 tests verts** : calculs monétaires, cast, connexion, invitation, matrice des rôles, fiche du centre, gestion des utilisateurs, profil et double authentification.
- **Pint : propre. Larastan niveau 6 : 0 erreur.**
- Migrations rejouables (`migrate:fresh --seed`).
- Captures d'écran dans `docs/screens/`.

---

## Phase 2 — Référentiels (22/12/2026)

### Environnement

- **OPcache activé** dans `php.ini` de Laragon (une sauvegarde a été conservée : `php.ini.bak-citywork`) : `opcache.enable=1`, `opcache.enable_cli=1`, `revalidate_freq=0` pour que les fichiers modifiés soient pris en compte immédiatement en développement. La suite de tests passe de 103 s à 41 s.
- PHPStan (archive phar) produit des erreurs internes quand OPcache est actif en ligne de commande : le script `composer stan` le désactive pour lui seul (`-d opcache.enable_cli=0`).

### Modèle de données

- `formules` : prix en millimes **pour la période saisie** (jour, semaine, mois, trimestre, semestre, année) ; majoration annuelle en centièmes de pour cent (500 = 5 %) ; indicateur « réserve un bureau ». L'**équivalent mensuel** (prix × périodes par an ÷ 12, arrondi au millime demi-supérieur) est calculé et non stocké, pour qu'un changement de prix ne laisse jamais deux valeurs incohérentes.
- `contrats.prix_mensuel` **vide = prix de la formule** ; rempli = prix négocié (ou issu d'une majoration). C'est ce qui rend vraie la règle « changer de formule supprime le prix négocié » : la colonne repasse à vide.
- Un contrat par période : le renouvellement crée un nouveau contrat lié au précédent (`precedent_id`) ; l'ancien passe au statut `renouvele` et devient non modifiable (historique).
- `occupations` : bornes **incluses** ; `contrat_id` renseigné = réservation issue d'un contrat (étiquette « Contrat »). La table de bureaux s'appelle `bureaux` (pluriel français).
- `clients.identifiant_fiscal` (matricule fiscal ou CIN) est **chiffré** (cast `encrypted`) et exclu du journal d'audit pour ne jamais y apparaître en clair. Conséquence : ce champ n'est pas cherchable.
- État d'un contrat (actif, expire dans N jours, expiré, à venir, renouvelé) **calculé** à partir des dates (alerte à 30 jours, `config/citywork.php`).

### Règles de gestion et interprétations

- **Renouvellement** : le cahier des charges dit « démarre à la fin du précédent ». Avec des bornes incluses, le nouveau contrat commence **le lendemain** de la fin (sinon le dernier jour serait facturé et réservé deux fois), ou **aujourd'hui** si le contrat a expiré. Durée : 12 mois moins un jour (01/04/2027 → 31/03/2028).
- **Majoration cumulative** : elle s'applique au prix effectif du contrat précédent (1 000 → 1 050 → 1 102,500), arrondie au millime demi-supérieur. Sans majoration, le prix négocié éventuel est conservé.
- **Bureau au renouvellement** : même bureau réservé pour la nouvelle période ; s'il est pris, le contrat est quand même renouvelé et un avertissement nomme le client et la période en conflit.
- **Chevauchement** : refusé sur un même bureau, avec un message précis (« Le bureau X est déjà réservé par Y du … au … »). Le bureau est verrouillé (`lockForUpdate`) pendant la vérification pour éviter deux réservations simultanées. Une réservation qui commence le lendemain de la fin d'une autre est acceptée.
- **Bureau obligatoire** à la création si la formule en réserve un **et** qu'au moins un bureau est libre sur toute la période ; sinon le contrat est créé sans bureau (message d'information).
- **Libérer** une réservation : si elle a déjà commencé, elle se termine la veille (l'historique d'occupation est conservé) ; sinon elle est supprimée.
- **Création d'un client** : fiche, premier contrat (12 mois par défaut, prix de la formule) et réservation du bureau en une seule transaction ; si le bureau vient d'être pris, rien n'est enregistré.
- **Compte comptable** : prochain numéro libre de la série 411 (411001…411999, puis 4111000…), proposé dans le formulaire et modifiable ; l'unicité est garantie par un index unique, avec nouvel essai automatique en cas de création simultanée.
- **Suppression d'un client** : interdite s'il a des factures ou devis. Cette vérification (`Client::documentsComptablesCount()`) renvoie 0 tant que la facturation n'existe pas ; elle sera branchée en phase 3. Sinon, suppression en cascade du courrier, des réservations et des contrats, après une confirmation qui en donne le détail.
- **Formule** : suppression impossible dès qu'un contrat (même ancien) l'utilise.
- **Courrier** : date de réception ≤ aujourd'hui ; notification e-mail facultative (en file d'attente, Mailable `CourrierRecu`), cochée par défaut et désactivée si le client n'a pas d'adresse ; remise individuelle, par sélection ou « tout remettre » depuis la fiche client ; annulation d'une remise faite par erreur.

### Droits

- L'accueil reçoit aussi `bureaux.voir` et `courrier.voir` (il gérait déjà ces modules, mais ne les voyait pas dans le menu). Il consulte les clients sans pouvoir les modifier ; il n'a accès ni aux formules ni aux contrats.
- Le comptable consulte tout (clients, contrats, formules, bureaux, courrier) sans rien modifier.

### Interface

- Pages : Clients (liste, filtres par formule et état du contrat, création en tiroir), fiche client (contrat en cours, renouvellement avec aperçu, historique, réservations, courrier, coordonnées), Contrats (compteurs par état, renouvellement depuis la liste), Formules (sélecteur d'unité d'affichage des prix, aperçu de l'équivalent mensuel à la saisie), Bureaux (indicateurs « Situation au », plan en tuiles vert/ambre, frise mensuelle, liste des réservations, gestion des bureaux), Courrier (saisie rapide pensée pour la tablette, remise par lot).
- Tableau de bord : clients actifs, taux d'occupation, courrier à remettre et contrats à renouveler sont désormais réels ; facturation et impayés arrivent en phase 3.
- La palette Ctrl+K trouve les clients (nom, contact, compte, e-mail, téléphone).

### Performance

- Rendu mesuré dans l'application : 60 à 90 ms par liste, 4 à 12 requêtes SQL, sans N+1 (chargements anticipés et `preventLazyLoading`).
- Le temps de réponse vu par le navigateur avec le serveur de développement PHP (mono-processus, sans cache de configuration) varie fortement sur ce poste, qui manque de mémoire : il n'est pas représentatif. À mesurer sur le VPS avec PHP-FPM, OPcache et `php artisan optimize`.

### Qualité à la fin de la phase 2

- **Pest : 146 tests verts** (77 nouveaux) : équivalent mensuel pour chaque période, pourcentages, CRUD et suppression des formules, numérotation 411, création du client avec contrat et bureau, chiffrement de la CIN, bureau obligatoire, chevauchements et jour adjacent, libération, majoration cumulative et arrondi, dates de renouvellement, conflit de bureau au renouvellement, double renouvellement refusé, changement de formule, suppression en cascade, courrier et notification, matrice des rôles, palette.
- **Pint : propre. Larastan niveau 6 : 0 erreur.** Migrations rejouables (`migrate:fresh --seed`), données de démonstration réalistes (6 formules dont une salle de réunion à la journée, 8 bureaux, 12 clients, un historique de renouvellement, du courrier).
- Captures 13 à 28 dans `docs/screens/`.
