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
