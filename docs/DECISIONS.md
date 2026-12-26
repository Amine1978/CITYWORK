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
- **Double authentification** (TOTP) proposée aux rôles **admin** et **comptable**, optionnelle (rendue obligatoire le 26/12/2026, voir plus bas). Activer, désactiver ou régénérer les codes demande de confirmer le mot de passe (pendant 3 h).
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
- **Suppression d'un client** : interdite s'il a des factures ou devis. Cette vérification (`Client::documentsComptablesCount()`) compte les factures et devis depuis la phase 3. Sinon, suppression en cascade du courrier, des réservations et des contrats, après une confirmation qui en donne le détail.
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


## Phase 3 — Facturation (22/12/2026)

### Numérotation

- Table `document_sequences` (type, année, dernier numéro ; unique sur type + année). Le numéro est pris **dans la transaction qui émet le document** : la ligne du compteur est verrouillée (`lockForUpdate`), incrémentée, et le verrou n'est libéré qu'au commit. Si l'émission échoue, la transaction est annulée et le numéro n'est pas consommé : **ni trou ni doublon**. Le service refuse d'être appelé hors transaction.
- Formats `FA-AAAA-NNNN`, `DV-AAAA-NNNN`, `AV-AAAA-NNNN` ; le compteur repart à 1 chaque année (année de la date du document).
- **Problème trouvé par le test de concurrence** : la création du compteur d'une nouvelle année par plusieurs processus en même temps provoquait des interblocages MySQL (erreur 1213, verrous d'intervalle). Correctif : vérification sans verrou de l'existence de la ligne, création si besoin sur une **connexion séparée en autovalidation** (`insertOrIgnore`, donc immédiatement visible et sans risque de doublon), puis verrouillage. Le test lance 4 vrais processus PHP qui tirent 15 numéros chacun : 60 numéros distincts et consécutifs.
- Exception assumée : un **devis supprimé** (autorisé tant qu'il n'est pas converti) laisse son numéro inutilisé. Les factures et avoirs, eux, ne sont jamais supprimés.

### Factures

- **Immuables une fois émises** : des gardes sur le modèle refusent toute modification et toute suppression (exception `FactureImmuable`), y compris des lignes. Seules les colonnes de suivi changent : statut, montant réglé, `mois_actif`. Il n'y a pas de brouillon : une facture est émise dès sa création.
- **Coordonnées figées** : le client (raison sociale, MF/CIN, adresse, téléphone, e-mail, compte) et le centre sont copiés sur la facture à l'émission. La copie du client est chiffrée, car elle contient le MF/CIN. Modifier une fiche ne change donc jamais une facture déjà émise.
- **Totaux** : TVA 19 % calculée une fois sur le total HT, arrondie au millime demi-supérieur ; timbre 1,000 TND ; net = TTC + timbre. Le taux et le timbre sont enregistrés sur chaque pièce pour qu'un changement futur ne modifie pas l'historique.
- Échéance = date + 15 jours. **Modèle** (Classique, Moderne ou Sobre) enregistré à l'émission à partir du réglage du centre ; le sélecteur de l'aperçu ne fait que changer l'affichage.

### Facturation des abonnements

- **Une facture d'abonnement par client et par mois**, garantie par un index unique (client, `mois_actif`). Deux clics simultanés ne peuvent donc pas créer de doublon : le second est ignoré. Les factures issues d'un devis n'utilisent pas cette colonne et ne bloquent rien.
- Contrats pris en compte : ceux dont la période recoupe le mois (y compris un contrat renouvelé ou expiré en cours de mois). Si plusieurs contrats couvrent le mois, c'est **le plus récent** qui est facturé.
- **Prorata** (décision du 24/12/2026, remplace « pas de prorata ») : un mois incomplet est facturé au prorata des jours loués (voir « Période de location sur les pièces »). La ligne suit le cahier des charges : `Formule – AAAA-MM – Période : du … au …`, la période étant la période de location du mois facturé (du 1er au dernier jour, bornée par le début et la fin du contrat) — corrigé le 24/12/2026 : auparavant la durée du contrat.
- Facturation possible de 12 mois en arrière à 1 mois en avance, avec un aperçu des clients à facturer et de ceux déjà facturés.

### Règlements

- Six modes. Le numéro est obligatoire pour un chèque ou une traite, l'échéance pour une traite. Le numéro et la banque ne sont conservés que pour ces deux modes.
- Montant strictement positif et **jamais supérieur au reste** ; date au plus tard aujourd'hui. La facture est verrouillée pendant l'enregistrement, pour éviter que deux saisies simultanées ne dépassent le net.
- Statut recalculé à chaque saisie ou suppression : à payer, partiel (« reste X »), payée. Un règlement **déjà rapproché** (phase 5) ne peut pas être supprimé.

### Avoirs

- Un avoir annule **toute** la facture (pas d'avoir partiel pour l'instant), avec un motif obligatoire. Il reprend les mêmes montants et est numéroté `AV-`. Il n'est possible que si **aucun règlement** n'est enregistré : il faut d'abord supprimer les règlements, ce qui évite de devoir gérer des remboursements.
- La facture annulée libère son mois : l'abonnement peut être refacturé. Elle reste consultable, avec l'aperçu de l'avoir.

### Devis

- Quantité proposée : nombre de jours pour une formule à la journée (salle de réunion) ; sinon nombre de mois de la période, un demi-mois ou plus comptant pour un mois. Pour une formule à la journée, la période proposée est ramenée à une journée.
- Prix unitaire proposé : celui du contrat du client s'il a la même formule (prix négocié), sinon le tarif de la formule. Les deux valeurs restent modifiables.
- Validité de 30 jours. Un devis **expiré ne se convertit pas** : il faut en refaire un, pour que le prix soit revu. Conversion en un clic, une seule fois (verrou, index unique sur `factures.devis_id`) ; la facture affiche la référence du devis.

### Droits

- Admin : tout. **Comptable** : consulte les factures et devis et saisit ou supprime les règlements, mais ne facture pas, n'émet pas d'avoir et ne crée pas de devis (le cahier des charges le cantonne aux règlements et à la lecture). **Accueil** : aucun accès à la facturation.
- La suppression d'un client est désormais refusée dès qu'il a une facture ou un devis.

### Interface

- **Factures** : indicateurs (facturé du mois, reste à encaisser, retard, encaissé du mois) ; filtres par statut (ouvertes, en retard…), type et période ; tri ; bouton « Régler » par ligne. Sur tablette, les colonnes secondaires sont masquées.
- **Fiche facture** : aperçu fidèle au futur PDF, avec les trois modèles et un tampon « Payée » ou « Annulée » ; situation (net, réglé, reste, barre de progression) ; historique des règlements ; règlement en tiroir ; impression propre.
- **Devis** : liste avec état (en attente, expiré, converti), création en tiroir avec aperçu des totaux, aperçu et conversion.
- **Fiche client** : boutons « Facturer ce client » et « Nouveau devis », carte des dernières factures avec le reste à payer.
- **Tableau de bord** : facturé du mois (TTC) et impayés désormais réels, liste des factures à régler.
- La palette Ctrl+K trouve aussi les factures et les devis.
- Les documents utilisent une mise en page en tableaux avec styles intégrés, pour que DomPDF les reproduise en phase 4 (PDF et Word arrivent en phase 4, ainsi que l'export Excel de l'état de facturation).

### Qualité à la fin de la phase 3

- **Pest : 217 tests verts** (71 nouveaux) : totaux, TVA et arrondi, numérotation concurrente avec de vrais processus, changement d'année, numéro non consommé en cas d'échec, une seule facture d'abonnement par mois (y compris au niveau de la base), choix du contrat le plus récent, immuabilité, coordonnées figées, règlements partiels et statuts, règles des chèques et traites, montant supérieur au reste, avoirs et refacturation, devis (quantités, tarifs, expiration, conversion unique), droits par rôle, pages.
- **Pint : propre. Larastan niveau 6 : 0 erreur.** Migrations rejouables. Données de démonstration sur trois mois : 34 factures, des règlements de tous les modes, des paiements partiels, des retards, trois devis (dont un converti et payé) et un avoir.
- Captures 29 à 45 dans `docs/screens/`, dont le mode sombre, l'impression et la tablette.


## Phase 4 — Documents et exports (22/12/2026)

### Principe : un seul contenu par document

- Chaque document est décrit une seule fois : les données viennent de `App\Support\Documents` (facture, devis, avoir) ou de `App\Support\Actes` (contrat, attestation). Le même gabarit Blade sert à l'aperçu, à l'impression et au PDF. L'aperçu à l'écran est donc fidèle au PDF.
- **PDF** (DomPDF) : enveloppe `documents/pdf` qui ne fait qu'ajuster la police (DejaVu Sans, qui contient tous les caractères utilisés, dont l'espace fine des milliers), les marges A4 et la taille du texte. Les polices sont embarquées en partie seulement : 25 à 40 Ko par document, au lieu de 880 Ko.
  - Deux pièges de DomPDF, corrigés et commentés dans le code. Les marges `@page` passent par l'élément `html`, qu'il ne faut pas remettre à zéro. Un `width: 100 %` sur le bloc du document le faisait déborder à droite, d'où une largeur utile explicite de 184 mm.
- **Word (.docx)** :
  - les pièces sont construites avec PhpWord à partir des mêmes données, avec les couleurs du modèle choisi (Classique, Moderne, Sobre) ;
  - le contrat et l'attestation sont produits à partir du HTML du modèle Blade (`Html::addHtml`) : le texte n'est écrit qu'une fois ;
  - les classes CSS sont traduites en styles que Word comprend ;
  - chaque cellule se termine par un paragraphe, sinon Word signale un fichier endommagé.
- Le PDF s'ouvre dans un nouvel onglet ; le Word se télécharge. Les deux respectent le modèle affiché à l'écran (paramètre `modele`). Une facture garde sinon le modèle enregistré à son émission.
- Chaque téléchargement est tracé dans le journal d'audit (journal « documents »).

### Contrat et attestation

- **Intitulé** : « Contrat de domiciliation d'entreprise » pour une formule de domiciliation, « Contrat de location d'espace de travail » sinon. Une formule est reconnue comme domiciliation si elle ne réserve pas de bureau et que son nom contient « domicil » (hypothèse simple, sans nouveau champ ; à revoir si d'autres intitulés apparaissent).
- **Huit articles** : objet (bureau attribué, espace partagé ou adresse du siège), durée, prix et majoration (prix effectif du contrat, donc le prix négocié, et majoration cumulative si la formule en a une), paiement sous 15 jours, obligations du centre, obligations du client, résiliation avec préavis d'un mois (`config/citywork.php`), litiges devant les tribunaux de Tunis (ville réglable). Bloc de signatures « Lu et approuvé ».
- Le contrat est daté du **début de la période** (« Fait à Tunis, le … »). L'attestation est datée **du jour** et passe au passé (« a été domiciliée ») quand le contrat est terminé, pour ne jamais certifier une domiciliation échue.
- Textes dans `resources/views/documents/actes/` (Blade simple, sans logique métier). Un bandeau sur l'aperçu rappelle que le modèle doit être **validé par un juriste** ; ce bandeau n'apparaît pas dans le document produit.
- **Droits** : le contrat est réservé aux personnes qui voient les contrats (admin, comptable). L'**attestation est aussi ouverte à l'accueil**, qui la remet au client.
- Accès : menu « Documents » sur le contrat en cours et sur l'historique de la fiche client, icône dans la liste des contrats ; onglets Contrat / Attestation sur la page d'aperçu.

### État de facturation (Excel)

- Bouton « Exporter » sur la liste des factures (admin et comptable, permission `exports.voir`). La période proposée est celle des filtres, sinon le mois en cours ; elle est limitée à 3 ans.
- **Feuille Factures** : les colonnes demandées, plus une ligne de totaux et une mention des factures annulées. Le compte est écrit en texte, les dates en vraies dates Excel (jj/mm/aaaa) et les montants en nombres au format `#,##0.000`. L'en-tête est figé et filtrable.
- **Feuille Synthèse mensuelle** : nombre, HT, TVA, net, encaissé, reste par mois, avec un total.
- **Factures annulées par avoir** : listées (avec le numéro de l'avoir), mais **exclues des totaux et de la synthèse**, puisque l'avoir les neutralise.
- Les factures retenues sont celles dont la **date d'émission** est dans la période. « Réglé » et « reste » sont les montants au jour de l'export.
- Les calculs se font en millimes (entiers). La division par 1 000 n'a lieu qu'à l'écriture de la cellule, car Excel ne stocke que des nombres décimaux. Les totaux sont calculés en entiers puis écrits, et non recalculés par Excel.
- La feuille commune `App\Exports\Feuilles\Feuille` (en-tête, formats, totaux, notes) servira aux exports de la phase 5 (journal de caisse, chèques et traites).

### Qualité à la fin de la phase 4

- **Pest : 245 tests verts** (28 nouveaux) :
  - PDF et Word de la facture, de l'avoir et du devis ;
  - montants, règlements et coordonnées figées dans le Word ;
  - même gabarit pour le PDF et l'aperçu ;
  - journal d'audit, format refusé, droits ;
  - intitulés et huit articles du contrat, prix négocié, majoration présente ou absente ;
  - attestation (y compris au passé) ;
  - conversion du HTML en Word, accès de l'accueil à l'attestation seulement ;
  - état de facturation : lignes, totaux hors annulées, synthèse, période ;
  - fichier Excel relu avec PhpSpreadsheet : feuilles, en-têtes, nombres, formats, totaux, filtre ;
  - export depuis la liste et validation de la période.
- **Pint : propre. Larastan niveau 6 : 0 erreur.** Migrations rejouables (aucune nouvelle migration dans cette phase).
- Captures 46 à 58 dans `docs/screens/` :
  - aperçus du contrat et de l'attestation, menus de téléchargement, export ;
  - mode sombre, tablette de l'accueil ;
  - rendus des PDF réels et aperçu de l'état Excel.
- Le rendu des fichiers Word a été vérifié par leur structure (XML valide, relecture par PhpWord, contenu). Il n'a pas été ouvert dans Microsoft Word sur ce poste : à contrôler à la recette.


## Phase 5 — Trésorerie (22/12/2026)

### Journal de caisse

- Liste des règlements dont la **date de règlement** tombe dans la période (le mois en cours par défaut ; raccourcis aujourd'hui, ce mois, mois précédent, cette année), filtrables par mode et par recherche (référence, n°, banque, facture, client).
- Les totaux par mode sont calculés en SQL, en millimes. Les six modes s'affichent toujours, ceux sans règlement à zéro. Un clic sur un mode filtre le détail.
- Export Excel (admin et comptable) :
  - feuille **Journal** : date, mode, référence, n°, banque, échéance, facture, client, **compte comptable**, montant, encaissé le, origine (saisie ou relevé), plus une ligne de total ;
  - feuille **Par mode** : nombre et total par mode ;
  - l'export suit le mode filtré.
- L'export réutilise la feuille Excel commune de la phase 4. Chaque export est tracé dans le journal d'audit.

### Chèques et traites à encaisser

- **Effet à encaisser** : un règlement par chèque ou par traite qui n'est pas encore rapproché (`rapproche_le` vide). Les autres modes sont considérés comme encaissés dès leur saisie.
- **Retard** :
  - un chèque est en retard N jours après sa réception, N étant le délai de la fiche du centre (10 par défaut, déjà réglable depuis la phase 1) ;
  - une traite est en retard une fois son échéance passée (à défaut d'échéance, la date de réception sert de repère) ;
  - le filtre « en retard » est fait en SQL, comme les indicateurs.
- **« Marquer encaissé »** (admin et comptable) : une fenêtre demande la date de crédit en banque. Cette date ne peut ni précéder la réception ni dépasser aujourd'hui. L'encaissement remplit `rapproche_le`, comme le rapprochement : un effet encaissé à la main ne sera donc plus proposé au rapprochement.
- Indicateurs (total, retards, nombre de chèques, nombre de traites), export Excel des effets filtrés, et tuile sur le tableau de bord : montant en attente et nombre en retard, avec un lien vers les effets en retard.

### Rapprochement bancaire

- **Lecture du relevé** (`LecteurReleve`) :
  - formats .xlsx, .xls, .csv (séparateur `;` ou `,` détecté, encodage deviné), et collage de lignes `date;libellé;montant[;référence;compte]` ;
  - la ligne d'en-tête est cherchée dans les 15 premières lignes, sans tenir compte des accents, de la casse ni de la ponctuation ; un titre peut donc la précéder ;
  - les dates peuvent être des dates Excel ou du texte (jj/mm/aaaa, aaaa-mm-jj…) ;
  - les montants sont convertis en millimes : `round(valeur × 1000)` pour une valeur numérique d'Excel, lecture exacte pour un texte (`Money::parse`) ;
  - une date ou un montant illisible arrête l'import avec le numéro de la ligne ; rien n'est enregistré à moitié.
- **Filtres** :
  - seuls les crédits dont le COMPTE commence par `411` sont retenus ;
  - les débits et les autres comptes sont comptés et affichés ;
  - les lignes sans date ni compte (solde, report, sous-total) sont ignorées sans être comptées ;
  - dans un collage, un montant négatif est un débit.
- **Mode détecté** : CHQ, CHEQ ou CHEQUE(S) en mot entier → chèque ; EFFET(S) ou TRAITE(S) → traite ; sinon virement. Les accents ne comptent pas ; « CHQUAREF » ne compte pas comme un chèque.
- **Chèque ou traite déjà saisi** : même mode, même numéro (espaces et zéros de tête ignorés : `0004521` = `4521`), même montant, et pas encore encaissé ⇒ le règlement est marqué « rapproché le » à la date du relevé, **sans nouveau règlement**. C'est tracé dans l'audit.
- **Score** (factures ouvertes dont le reste couvre le montant) :
  - points : numéro de facture dans le libellé +5 (aussi reconnu sans tirets), COMPTE égal au compte d'un client +4, montant égal au reste +3, mot de 4 lettres ou plus du nom du client +2 ;
  - quand le COMPTE est celui d'un client, la recherche se limite à ses factures ;
  - seuil : 3 points ; à égalité, la facture à l'échéance la plus ancienne.
  - Le détail du score est enregistré et affiché (« N° de facture +5 », etc.).
  - Dans un même relevé, les montants déjà proposés sont déduits du reste : on ne propose pas deux fois une facture au-delà de ce qu'il en reste.
- **Doublons** : empreinte date + montant + référence (ou libellé si la ligne n'a pas de référence), comparée aux relevés précédents et aux lignes du même fichier. Une ligne doublon n'est pas traitée, mais peut être remise à traiter.
- **Validation** :
  - ligne par ligne ou « valider toutes les suggestions » ;
  - le règlement est créé par l'action `EnregistrerReglement` de la phase 3 : facture verrouillée, jamais plus que le reste ;
  - il garde le mode détecté et la date du relevé, avec `source = releve` ;
  - il est encaissé d'office (`rapproche_le` = date du relevé), puisque la banque l'a crédité ;
  - pour un chèque ou une traite, le numéro est la Réf. valeur ;
  - une validation qui échoue (reste insuffisant depuis l'import, facture annulée) laisse la ligne à traiter et le signale.
- L'utilisateur peut **changer la facture** (fenêtre listant les factures possibles, les plus probables en premier, avec recherche), retirer la proposition, **ignorer** une ligne ou la remettre à traiter.
- Tables `releves_importes` (fichier, format, lignes lues, débits et autres comptes écartés, période) et `releve_lignes` (traçabilité : ligne d'origine, statut, facture, score, règlement, qui et quand).
- Fichier envoyé : 5 Mo au plus, extension contrôlée. Il est lu depuis une copie temporaire, puis supprimé : seules les lignes retenues sont conservées.
- Relevé d'exemple : `tests/fixtures/releve-exemple.xlsx`, au format réel avec un titre avant l'en-tête et une ligne de solde, plus sa copie `.csv`. Il couvre :
  - un chèque à rapprocher avec zéros de tête ;
  - un virement citant la facture ;
  - un versement reconnu au seul compte ;
  - une traite ;
  - un débit, un autre compte, un doublon et un crédit inconnu.
- La démonstration (`TresorerieSeeder`) importe un relevé construit sur les données existantes. Elle ajoute aussi un chèque récent et une traite non échue, pour montrer les deux états des effets.

### Droits

- Admin et comptable : journal, effets, rapprochement, exports. L'accueil n'y a pas accès (menu masqué, routes en 403).

### Qualité à la fin de la phase 5

- **Pest : 277 tests verts** (32 nouveaux), notamment :
  - lecture du relevé (.xlsx et .csv identiques, filtre 411, débits et autres comptes, colonnes manquantes, lignes collées, dates invalides) ;
  - détection du mode ;
  - chèque rapproché sans nouveau règlement (zéros de tête), et non rapproché si le montant diffère ;
  - scores, seuil, plafond du reste, restriction au compte, numéro sans tirets ;
  - doublons dans un fichier et entre imports ;
  - validation groupée (mode, date, source, encaissement, statuts) ;
  - changement de facture et refus au-delà du reste ; ignorer puis rétablir ;
  - journal : totaux par mode, filtres, export avec le compte client ;
  - effets : retards chèque et traite, délai réglable, « Marquer encaissé » avec contrôle de la date, export, tuile du tableau de bord ;
  - import depuis la page (envoi de fichier) et erreurs ;
  - droits par rôle ;
  - **parcours complet** du critère d'acceptation : client avec bureau, facture du mois, chèque, relevé, facture payée et chèque rapproché, état de facturation.
- **Pint : propre. Larastan niveau 6 : 0 erreur.** Migrations rejouées (`migrate:fresh --seed`).
- Captures 59 à 69 dans `docs/screens/` :
  - journal de caisse, chèques et traites, fenêtre « Marquer encaissé » ;
  - import du relevé (fichier et collage), lignes du relevé et choix de la facture ;
  - tableau de bord, mode sombre, tablette du comptable.
- **Tests et horloge simulée** : l'envoi de fichier simulé par Livewire perd le contenu du fichier quand le test avance l'horloge. Ces tests envoient donc le fichier à l'heure réelle, puis reviennent à la date du scénario.
- **Échec isolé** : un test de numérotation d'abonnement a échoué une fois sur une exécution complète (FA-2027-0002 attendu 0001). Il n'a pas été reproduit sur trois exécutions complètes suivantes ; à surveiller.

## Phase 6 — Relances, portail client, tableau de bord, audit (22/12/2026)

### Relances

- **Liste** : factures ouvertes dont l'échéance est dépassée, avec le retard en jours, le nombre de relances envoyées et la date de la dernière. Les relances en échec ne comptent pas.
- **Niveau** selon le nombre déjà envoyé : 0 → Rappel de paiement, 1 → Deuxième rappel (règlement sous 8 jours, date calculée), 2 et plus → Dernier avis (suspension possible des services, dont la domiciliation). Le montant cité est toujours le **reste à payer**.
- **Aperçu modifiable** : objet et message proposés depuis `lang/fr/relances.php` (textes modifiables), éditables avant l'envoi, bouton « Rétablir le texte proposé ».
- **Envoi** : la relance est enregistrée (table `relances` : niveau, destinataire, objet, message, montant, auteur, statut) puis envoyée par une tâche en file d'attente (`EnvoyerRelance`, 3 essais). Statuts : en file → envoyée, ou échec avec le message d'erreur. La facture est jointe en PDF et la réponse va à l'e-mail du centre. Chaque envoi est tracé dans l'audit.
- **Refus** : facture réglée ou annulée, client sans e-mail, objet ou message vide.
- **Automatique (option)** : commande `citywork:relances` (`--dry-run` pour simuler), planifiée chaque jour à `CITYWORK_RELANCES_HEURE` (08:00 par défaut) seulement si `CITYWORK_RELANCES_AUTO=true`. Elle relance au plus une fois tous les `CITYWORK_RELANCES_INTERVALLE` jours (7 par défaut) et au plus trois fois par facture. **Hypothèse** : désactivée par défaut, le centre choisit de l'activer.
- **Droits** : admin uniquement (permission `relances.gerer`, comme prévu en phase 1). Le comptable n'y a pas accès ; à confirmer si vous souhaitez le lui ouvrir.

### Portail client

- **Un compte par client** : `users.client_id` (unique). L'admin invite le client depuis sa fiche (carte « Portail client ») ; l'invitation part à l'e-mail du client, réutilise le parcours d'invitation existant (lien signé, choix du mot de passe), et peut être renvoyée. L'accès peut être suspendu ou réactivé. L'invitation est refusée si l'e-mail est déjà celui d'un autre utilisateur.
- **Isolation en deux couches** :
  - **scope global** `PortailScope` (trait `RestreintAuPortail`) sur Client, Contrat, Facture, Devis, Avoir, Reglement, Courrier, Occupation et Relance : pour un compte client, toute requête ne voit que les données de son client (une donnée d'un autre client est introuvable, donc 404) ;
  - **policies** : un client ne voit que ses factures, devis et contrats ; l'attestation n'est proposée que pour un contrat de domiciliation.
  Le personnel, les commandes et les files d'attente ne sont pas concernés.
- **Pages** :
  - Accueil : reste à payer (et retards), courrier à retirer, contrat (formule, bureau, période, prix mensuel), téléchargement du contrat et de l'attestation, factures à régler, derniers règlements ;
  - Factures : filtre « à régler », règlements de chaque facture, PDF ;
  - Devis : état, validité, facture issue, PDF.
- **Téléchargements** : routes `/portail/...` qui réutilisent `DocumentController` (PDF uniquement), donc les mêmes gabarits que le back-office.
- Un client ne peut pas ouvrir le back-office (redirigé vers son portail), et le personnel est redirigé vers le tableau de bord s'il ouvre le portail.

### Tableau de bord

- **Graphiques ApexCharts** (chargé à la demande, environ 150 Ko compressés, seulement sur le tableau de bord) :
  - facturation mensuelle sur 12 mois : facturé TTC (hors factures annulées) et encaissé ;
  - encaissements par mode, en anneau, sur 12 mois ;
  - taux d'occupation mensuel moyen : jours-bureau réservés ÷ (bureaux × jours du mois), sur le nombre de bureaux actuel.
- Les graphiques suivent le thème clair ou sombre et respectent « réduire les animations ». Chacun est doublé d'un tableau de données lisible par les lecteurs d'écran.
- **Mini-courbes** sur les tuiles Facturé du mois et Taux d'occupation (6 derniers mois).
- Séries calculées en millimes (`App\Services\TableauDeBord`), converties en dinars seulement pour l'affichage. Les graphiques financiers sont masqués pour l'accueil, qui garde l'occupation.
- La carte « Mise en route » disparaît quand toutes les étapes sont faites.

### Journal d'audit

- Page admin (Paramètres → Journal d'audit). Filtres : texte, domaine, auteur (dont « Système »), période. Une fenêtre de détail montre les champs avant/après.
- Les événements par défaut (created, updated, deleted) sont traduits.

### Accessibilité et performance

- **Accessibilité** :
  - lien « Aller au contenu » sur le portail ;
  - navigation du portail avec `aria-current` ;
  - boutons icônes avec libellé masqué ;
  - filtres en `aria-pressed` ;
  - tableaux de données cachés derrière les graphiques.
- **Performance** : sans N+1.

  | Page | Requêtes SQL | Temps SQL |
  |---|---|---|
  | Tableau de bord | 24 | 43 ms |
  | Clients | 7 | 9 ms |
  | Factures | 11 | 13 ms |
  | Relances | 6 | 7 ms |
  | Audit | 8 | 6 ms |

  Sous `php -S` en mode debug sur Windows, la réponse complète prend 150 à 300 ms. En production (OPcache, `php artisan optimize`, PHP-FPM), le rendu passe sous l'objectif de 200 ms.

### Qualité à la fin de la phase 6

- **Pest : 297 tests verts** (20 nouveaux), notamment :
  - relances :
    - les trois niveaux et le reste cité ;
    - pièce jointe et file d'attente ;
    - échec qui ne compte pas ;
    - refus d'une facture réglée et d'un client sans e-mail ;
    - automatique avec intervalle et plafond de trois ;
    - page et droits ;
  - portail :
    - scope sur tous les modèles ;
    - personnel non restreint ;
    - pages sans données d'autres clients ;
    - téléchargements autorisés et 404 sur les pièces d'un autre client ;
    - attestation refusée hors domiciliation ;
    - redirections ;
    - invitation, suspension et adresse déjà prise ;
  - audit : filtres et détail ;
  - tableau de bord : séries de facturation, encaissements par mode et occupation calculés à la main.
- **Pint : propre. Larastan niveau 6 : 0 erreur.** Migrations rejouées (`migrate:fresh --seed`).
- **Démonstration** :
  - compte portail `portail@citywork.tn` (Kairouan Textile, domiciliation) ;
  - trois relances déjà envoyées.
- Captures 70 à 82 dans `docs/screens/` :
  - tableau de bord avec graphiques (clair et sombre) ;
  - relances (retards, aperçu, journal) ;
  - journal d'audit et détail ;
  - fiche client avec l'accès portail ;
  - portail : accueil, factures, devis, mobile, sombre.

## Après la phase 6 — Serveur SMTP (22/12/2026)

- **Choix validé** : le SMTP de l'hébergeur du domaine `citywork.tn`, en **production uniquement**. En local, les e-mails restent capturés par Mailpit, pour ne jamais écrire aux adresses fictives de la démonstration.
- **`.env.production.example`** : modèle complet pour le VPS (debug coupé, sessions chiffrées, Redis). Le bloc SMTP est commenté : 465/SSL ou 587/STARTTLS, nom EHLO, expéditeur appartenant au compte SMTP. Les secrets restent hors du dépôt.
- **Vérification** :
  - commande `citywork:mail-test [adresse]` ;
  - carte « Envoi des e-mails » sur la fiche du centre (admin) : serveur, port, sécurité, expéditeur, bandeau « mode test » quand les e-mails sont capturés localement, bouton d'e-mail de test.
  L'e-mail de test est envoyé **sans file d'attente** pour montrer tout de suite l'erreur du serveur (identifiants, port, chiffrement). Il est limité à 5 par minute et tracé dans l'audit.
- **Hypothèses à confirmer avec l'hébergeur** :
  - nom du serveur (`mail.citywork.tn` dans le modèle) et port ;
  - boîte d'envoi (`contact@citywork.tn`) ;
  - **quota d'envoi horaire** : les relances automatiques sont envoyées une à une par la file d'attente, donc un quota de l'ordre de 100 à 300 par heure suffit pour le volume du centre.
- Délivrabilité : SPF, DKIM et DMARC à vérifier dans la zone DNS (README).
- Tests : 7 nouveaux (configuration et mode test, page, erreur serveur, limite, commande, rendu). **304 tests verts**, Pint et Larastan propres. Capture 83.

## Après la phase 6 — Logo et charte (22/12/2026)

- **Logo officiel** reçu (PNG 175 × 148 px, fond blanc), placé dans `resources/brand/citywork-logo.png` et chargé par `CharteSeeder` pour la démonstration.
- **Page Paramètres → Logo et charte** (admin) :
  - deux logos : fond clair, et fond sombre en option. Sans logo pour fond sombre, le logo clair est posé sur un cartouche blanc ;
  - formats SVG, PNG, JPEG ou WebP, 1 Mo au plus ;
  - avertissement quand le logo est en basse résolution.
- **Fond retiré automatiquement** : un logo matriciel dont le bord est uni et clair (c'est le cas du logo reçu) est rendu transparent au téléversement, par remplissage depuis les bords. Le logo se pose ainsi sur tout fond, sans carré pâle.
- **Sécurité** :
  - SVG nettoyés : scripts, gestionnaires d'événements, `foreignObject`, liens externes et entités XML retirés ;
  - fichiers sur le disque privé, servis par `/marque/{variante}` avec `Content-Security-Policy: sandbox` et `nosniff`.
- **Charte tirée du logo** (« Proposer depuis le logo ») :
  - **primaire** : la couleur saturée la plus présente ;
  - **accent** : couleur claire de la teinte la plus éloignée ;
  - **secondaire** : couleur foncée du logo, sinon bleu nuit dérivé de la primaire.
  Pour le logo CITYWORK : **primaire `#1060D8`** (bleu du nom), **secondaire `#1C3868`** (dérivé, le logo n'a pas de couleur foncée), **accent `#F0E008`** (jaune du « C »). Le rose `#F00060` et le turquoise `#28D8D8` restent affichés comme couleurs du logo. Proposition appliquée en démonstration, à valider.
- **Nuances** : chaque couleur donne les 11 nuances (50 à 950), en reprenant la luminosité (OKLCH) des échelles d'origine.
  - Les contrastes du design sont ainsi conservés.
  - La couleur de marque est posée telle quelle sur la nuance de même luminosité. L'accent clair devient la nuance 400 (fond des boutons d'accent).
  - Six contrôles WCAG AA (4,5:1) sont affichés avant d'appliquer, avec un aperçu (menu, boutons, lien, badge, en-tête de document) et un retour possible à la charte d'origine.
- **Application** : variables CSS injectées après le thème (prioritaires sur la couche Tailwind) pour les familles `primary`, `night` et une nouvelle famille **`accent`**. Elles s'appliquent aussi aux graphiques (lus dans les variables), aux illustrations, aux mini-courbes et à la couleur de la barre du navigateur mobile. Le favicon devient le logo.
- **L'ambre reste la couleur des états** (« à payer », « occupé », alertes), comme l'exige le cahier des charges : l'accent de marque a sa propre famille, pour qu'un jaune ou un rose de marque ne change pas le sens des badges. Les couleurs vert et rouge des états ne changent pas non plus.
- **Documents** :
  - facture, devis et avoir (modèles Classique : secondaire ; Moderne : primaire), contrat et attestation en PDF et en Word ;
  - le logo s'affiche en tête des documents ;
  - en Word, le logo n'apparaît que s'il est en PNG ou JPEG, PhpWord ne lisant pas le SVG ;
  - avec la charte d'origine, les couleurs historiques des modèles sont inchangées.
- **E-mails** : logo en en-tête (PNG, JPEG ou WebP ; un SVG laisse le nom du centre, car les messageries l'affichent mal).
- **Hypothèse** : le logo et les couleurs ne font pas partie de l'instantané d'une facture émise. Une facture déjà émise, retéléchargée, prend le logo actuel ; son contenu (montants, mentions, coordonnées figées) ne change pas.
- **Polices inchangées** (Bricolage Grotesque, Inter) : le logo n'impose pas de police de texte.
- **Tests** : 9 nouveaux. Ils couvrent les nuances, les contrastes, l'extraction sur le vrai logo et sur un SVG, le nettoyage SVG, le téléversement avec retrait du fond, l'application et le retour à l'origine, le service du logo, les documents PDF et Word, et les droits.
- **Tests fiabilisés** : deux tests de numérotation dépendaient d'un nom de client aléatoire ou du premier compteur de la table. C'est l'échec isolé noté en phase 5 ; il est corrigé.
- **313 tests verts**, Pint et Larastan propres. Captures 84 à 88.

## Après la phase 6 — Export comptable (22/12/2026)

- **Format universel** (choix validé) : écritures en partie double, au format Excel (feuilles Écritures et Balance) ou CSV.
  - Le CSV suit l'usage français : séparateur `;`, virgule décimale, dates jj/mm/aaaa, UTF-8 avec BOM pour Excel.
  - Colonnes : Journal, Date, Pièce, Compte, Libellé, Débit, Crédit, Tiers, Échéance.
  - C'est le format que tout cabinet ou logiciel (Sage, Ciel, EBP, Odoo…) importe avec un modèle d'import. Un format propriétaire pourra être ajouté plus tard.
- **Plan tunisien standard** (choix validé), modifiable dans « Comptes et journaux » (admin ; le comptable consulte) :
  - prestations `706` ; TVA collectée `4367` (corrigé avec le module Dépenses : `4366` est la TVA déductible) ; droit de timbre `4371` ;
  - banque `532` ; caisse `54` ;
  - chèques à encaisser `5111` ; effets à recevoir `4131` ;
  - journaux `VT`, `BQ`, `CA` ;
  - les comptes clients sont ceux des fiches (série 411), lus dans l'instantané de la facture.
- **Écritures** :
  - **facture** : client au débit (net), prestations, TVA et timbre au crédit ;
  - **avoir** : écriture inverse ;
  - **règlement** : client au crédit ; caisse pour les espèces ; banque pour le virement, la carte et « Autre » ;
  - **chèque ou traite** : compte d'attente (5111 / 4131) à la réception, puis virement vers la banque à la date d'encaissement ou de rapprochement. Cette option se désactive pour tout passer en banque dès la réception.
- **Contrôles** : chaque pièce est équilibrée (indicateur « Équilibré » sur la page). La balance de la période est jointe. Le solde des comptes 411 égale le reste à payer des factures de la période.
- **Pièces** : numéro de facture ou d'avoir. Un règlement n'ayant pas de numéro légal, sa pièce est `RG-000123` (identifiant interne, stable).
- **Hypothèse** : la balance ne contient que les mouvements de la période, sans report à nouveau. Le logiciel comptable reste la référence pour les soldes cumulés.
- **Traçabilité** : chaque téléchargement est tracé dans le journal d'audit (période, format, nombre de lignes).
- **Pagination** : le texte « Affichage de 1 à 50 sur N résultats » est maintenant traduit (`lang/fr.json`) sur toutes les listes ; il restait en anglais.
- **Tests** : 8 nouveaux, 321 verts. Captures 89 et 90.

### Modèles d'import Sage et Ciel (22/12/2026)

- **Sage 100 → FEC** :
  - le fichier des écritures comptables (18 colonnes : JournalCode, JournalLib, EcritureNum, EcritureDate, CompteNum, CompteLib, CompAuxNum, CompAuxLib, PieceRef, PieceDate, EcritureLib, Debit, Credit, EcritureLet, DateLet, ValidDate, Montantdevise, Idevise) ;
  - mise en forme : tabulations, dates AAAAMMJJ, virgule décimale, encodage ANSI (Windows-1252), fins de ligne CRLF ;
  - import dans Sage 100 avec le modèle d'import FEC livré par Sage (dossier « Modèles d'importation »). Sage ne publie pas de positions officielles pour son format ASCII propriétaire, alors que le FEC est normalisé et documenté ;
  - option « compte collectif clients » : rempli (ex. `411000`), il est placé en compte général et le compte 411NNN de la fiche passe en compte tiers. Vide, chaque client garde son compte 411NNN individuel.
- **Ciel Compta → XIMPORT.TXT** :
  - format historique « Ciel 2003 » à positions fixes, de 142 caractères :

    | Zone | Longueur |
    |---|---|
    | N° de mouvement | 5 |
    | Journal | 2 |
    | Date AAAAMMJJ | 8 |
    | Échéance | 8 |
    | Pièce | 12 |
    | Compte | 11 |
    | Libellé | 25 |
    | Montant | 13 |
    | Sens D/C | 1 |
    | Pointage | 12 |
    | Analytique | 6 |
    | Intitulé du compte | 34 |
    | `O2003` | 5 |

  - ASCII sans accents, CRLF ;
  - libellé abrégé : « Fact. », « Rgt », « Enc. » ou « Avoir », puis le client, le numéro de pièce ayant sa propre zone ;
  - les codes journaux doivent faire 2 caractères (VT, BQ, CA par défaut).
- **Montants à 3 décimales** (dinar) dans les deux formats : le dossier comptable doit être en TND.
- **À valider** par un essai d'import chez le cabinet. Sage permet de comparer avec un export fait par le même modèle ; Ciel, avec un export « Format Ciel ». Les positions sont centralisées dans `App\Exports\FormatsComptables` (constantes `CIEL` et `FEC_COLONNES`).
- **Tests** : 3 nouveaux. Ils vérifient les 18 colonnes, l'encodage ANSI et le compte collectif pour Sage ; les 142 caractères, les zones, l'équilibre par mouvement et l'ASCII pour Ciel. 324 tests verts. Capture 91.

## Après la phase 6 — Salles de réunion (22/12/2026)

Choix validés : créneaux demi-journée et journée, facture à la réservation avec forfait inclus, réservation par l'accueil et par les clients sur le portail, visiteurs externes en fiche « passager ».

- **Salles** (`salles`) : nom unique, capacité, équipements, tarif demi-journée et tarif journée (HT, en millimes), ouverte ou fermée.
  - L'admin les crée et les modifie.
  - Une salle déjà réservée ne peut pas être supprimée ; on la ferme.
- **Créneaux** : matin (8 h – 13 h), après-midi (14 h – 19 h) ou journée, modifiables dans `config/citywork.php`.
  - Une journée occupe les deux demi-journées.
  - Deux réservations confirmées ne se chevauchent jamais sur une même salle. La salle est verrouillée (`lockForUpdate`) pendant la vérification, et le message de refus nomme le client et le créneau en conflit, comme pour les bureaux.
  - Le portail affiche un message générique, sans nommer l'autre client.
  - Un créneau commencé ou passé est refusé, ainsi qu'une réservation au-delà de J+90 ou une capacité dépassée.
- **Forfait inclus** : nouveau champ des formules, « demi-journées de salle incluses par mois ». Pour la démonstration : Domiciliation Premium 1, Bureau privé duo 2.
  - Le décompte se fait par mois civil, d'après le contrat en cours à la date réservée, et une journée compte pour deux.
  - Une journée dont une seule demi-journée reste incluse est facturée « tarif journée − tarif demi-journée ».
  - Une annulation rend les demi-journées au forfait.
  - Le décompte est relu sous verrou du client, pour que deux réservations simultanées ne consomment pas deux fois la même demi-journée.
- **Facturation** :
  - type de facture **« Salle de réunion »** (FA-, même numérotation), une ligne `Salle de réunion X – jj/mm/aaaa – créneau (horaires)` ;
  - TVA 19 %, timbre et échéance à 15 jours, comme toute facture. Cette facture ne compte pas comme facture d'abonnement du mois ;
  - « Facturer » se fait réservation par réservation ; « Facturer les réservations passées » traite en lot les réservations payantes jusqu'à aujourd'hui ;
  - une réservation facturée ne s'annule plus : la correction passe par un avoir ;
  - une réservation entièrement incluse n'est pas facturée.
- **Droits** :
  - l'accueil et l'admin réservent et annulent (droits des bureaux) ;
  - seul l'admin facture (droit de facturation) et gère les salles ;
  - le comptable consulte.
- **Passager** : l'accueil crée en une étape un client « passager » (nom, téléphone, e-mail, MF/CIN facultatif) avec son compte 411, sans contrat, pour pouvoir le facturer. Il est signalé par un badge dans les clients.
  - **Hypothèse** : cette création rapide est permise à l'accueil, qui n'a pas le droit de gérer les fiches clients.
  - La suppression d'un client sans facture supprime aussi ses réservations de salle.
- **Portail** : nouvel onglet **Salles**.
  - Le client choisit une date et voit les créneaux libres de chaque salle, avec le prix après forfait et le solde de son forfait du mois. Il réserve en deux clics, avec un objet et un nombre de personnes facultatifs.
  - Il annule en ligne jusqu'à 24 h avant le début (réglable) ; passé ce délai, il contacte l'accueil.
  - Il ne voit que ses propres réservations (scope du portail).
- **Pas d'e-mail de confirmation** pour l'instant : le client voit sa réservation sur le portail. Un e-mail pourra être ajouté sur le modèle des relances.
- **Correction** : le logo s'affichait deux fois sur le portail en mode clair. Le cartouche du mode sombre gardait `inline-flex` en plus de `hidden`.
- **Tests** : 11 nouveaux, 335 verts. Ils couvrent :
  - les chevauchements, le passé, la capacité et la salle fermée ;
  - le forfait (journée à moitié incluse, mois suivant, restitution) ;
  - la facture unique, hors abonnement, le lot et le passager avec son compte 411 ;
  - les droits, l'isolation et l'annulation à 24 h sur le portail, et la suppression en cascade.
- Captures 92 à 94.

## Après la phase 6 — Signature électronique des contrats (22/12/2026)

Choix validés : signature intégrée simple ; signature du représentant pré-enregistrée ; lien par e-mail + portail ; suivi sans blocage de la facturation.

- **Table `signatures_contrats`** : une ligne par demande (envoyée, signée, annulée). Un nouvel envoi annule la demande ouverte, et un contrat déjà signé ne peut plus être renvoyé.
- **Texte figé à l'envoi** : les données de l'acte (`acte`), le HTML présenté (`document_html`) et son empreinte SHA-256 (`document_hash`). Le client signe exactement ce qu'il a lu, même si la fiche change ensuite.
- **Jeton du lien** : 48 caractères aléatoires, dont seule l'empreinte SHA-256 est stockée. La relance génère un nouveau jeton et prolonge de 14 jours. Les routes publiques sont limitées (`throttle:30,1`), en `noindex` et `no-referrer`.
- **Code de confirmation** : 6 chiffres hachés (bcrypt), 10 minutes, 60 s entre deux envois (et 10 envois par heure et par IP), 5 essais au plus. Les essais erronés sont enregistrés dans une transaction séparée, pour qu'une erreur ne les annule pas.
- **Image de signature** : décodée et réencodée en PNG par GD (taille, dimensions, contrôle « non vide »), jamais stockée telle qu'envoyée. Le mode « saisir mon nom » existe pour l'accessibilité.
- **Signature du représentant** : tracée ou téléversée dans la Fiche du centre ; un fond blanc est rendu transparent. Sans elle, le contrat porte la seule mention électronique (un avertissement s'affiche à l'envoi).
- **PDF scellé** : le contrat avec les deux signatures, plus une page « Certificat de signature » (empreinte du texte, signataire, e-mail vérifié, date et heure de Tunis, IP, navigateur, journal). L'empreinte du PDF (`pdf_hash`) est conservée. Stockage sur le disque privé `local`.
- **Accès au PDF** : le personnel avec `ContratsVoir`, le client sur le portail (scope `PortailScope` via le contrat), et le lien de signature pendant 30 jours. Envoi, relance et annulation exigent `ContratsGerer` (policy `signer`). Toutes les étapes sont inscrites au journal d'audit (`signatures`).
- **Factory clients** : le compte 411 est tiré entre 411100 et 411999, pour ne plus entrer en collision avec les tests qui fixent 411001 (échec aléatoire constaté).
- **À valider par un juriste** : la valeur probante d'une signature électronique simple en droit tunisien (loi n° 2000-83). Pour une signature qualifiée, il faudrait un prestataire agréé (TunTrust).
- Tests : `tests/Feature/Signatures/SignatureContratTest.php` (7). Captures 95 à 102.

## Après la phase 6 — Déploiement sur le VPS (22/12/2026)

Choix validés : Ubuntu 24.04 LTS ; installation directe (sans Docker) ; mise à jour par un script de déploiement ; domaine pas encore choisi (passé en paramètre `--domaine`).

- **Versions séparées et bascule atomique** : `releases/AAAAMMJJ-HHMMSS`, avec `shared/.env` et `shared/storage`, puis le lien `current` basculé par `mv -T`. Nginx passe `$realpath_root` à PHP-FPM, et OPcache ne revérifie pas les fichiers. PHP-FPM est rechargé et le worker relancé (`queue:restart`) à chaque bascule. On garde les 5 dernières versions, et `--retour` revient à la précédente.
- **Contrôle de santé** : après la bascule, `/up` doit répondre 200, en HTTPS ou sinon en HTTP ; une redirection ne compte pas. En cas d'échec, la version précédente est rétablie automatiquement. Puis `citywork:diagnostic` est lancé.
- **Code envoyé par archive** (`git archive`) depuis le poste : le projet n'a pas de dépôt distant. `--git URL` est prévu pour plus tard. L'archive exclut les tests, les captures et le prototype (`export-ignore`).
- **Compilation Vite sur le serveur** (Node 22, NodeSource) : les ressources compilées ne sont pas versionnées. Swap de 2 Go si la RAM est sous 2 Go.
- **Sécurité** :
  - utilisateur système `citywork` et pool PHP-FPM dédié ;
  - MySQL (utf8mb4, +01:00) et Redis (mot de passe, `noeviction` pour ne pas perdre de tâches) liés à 127.0.0.1 ;
  - secrets générés par `openssl` et jamais régénérés à la relance ;
  - un seul droit `sudo` : recharger PHP-FPM ;
  - UFW (SSH, 80, 443), fail2ban, mises à jour automatiques ;
  - cookies `Secure` et URL forcées en HTTPS en production (`URL::forceScheme`) ;
  - en-têtes de sécurité Nginx ; `.env` et fichiers cachés jamais servis.
- **`.env` de production** : journaux quotidiens gardés 30 jours au niveau `warning`, sessions chiffrées, `CITYWORK_SAUVEGARDES`.
- **Composer** est installé par l'installateur officiel dont la signature SHA-384 est vérifiée ; Node vient du dépôt APT signé de NodeSource (pas de `curl | bash`).
- **Sauvegarde quotidienne** : une archive (base `--single-transaction`, `storage/app`, `.env` avec APP_KEY) en mode 600, gardée 14 jours, avec une copie `rsync` distante en option. Sans APP_KEY, les CIN et les matricules chiffrés seraient perdus ; d'où aussi la consigne de la garder hors du serveur.
- **Commandes** :
  - `citywork:installer` est idempotent : rôles, fiche du centre, charte, premier administrateur avec un mot de passe saisi ou généré, e-mail vérifié. Sans `--email`, le mode non interactif saute la création de l'administrateur.
  - `citywork:diagnostic` fait 12 contrôles (ok, alerte ou erreur) et sort avec le code 1 en cas d'erreur.
  - Un témoin du planificateur est écrit chaque minute dans le cache, et `queue:prune-failed` tourne chaque jour.
- **Limite** : faute de WSL ou de Docker sur le poste, les scripts sont vérifiés (`bash -n`, fins de ligne LF, contenu de l'archive) mais **n'ont pas été exécutés sur Ubuntu**. Il faut un premier passage sur un serveur de test ou sur le VPS vide.
- Tests : `tests/Feature/Exploitation/ExploitationTest.php` (6).

## Après la phase 6 — Modèles de documents modifiables (22/12/2026)

Choix validés : articles et champs ; un modèle par type (contrat de domiciliation, contrat de location, attestation) ; versions avec comparaison et restauration ; réservé aux administrateurs (`ParametresGerer`).

- **Balisage léger plutôt qu'un éditeur HTML** : le texte saisi est toujours échappé ; seuls `**gras**`, `*italique*`, les listes en « - » et les paragraphes produisent du HTML (`p`, `br`, `strong`, `em`, `ul`, `li`), repris tel quel par DomPDF et PhpWord. Rien à nettoyer côté serveur, et aucun risque d'injection dans les PDF ou les pages publiques de signature.
- **Champs et conditions** (`App\Support\Gabarit`) :
  - les champs `{nom}` sont propres à chaque type (`TypeActe::champs()`) ;
  - `[si champ]…[sinon]…[/si]`, imbricables, gardent un texte selon qu'un champ est renseigné ;
  - les erreurs bloquent l'enregistrement : champ ou condition inconnus, balise mal formée, `[/si]` ou `[sinon]` orphelins, gras ou italique non refermés, accolade isolée.
- **Parties fixes** : en-tête, bloc des parties, « Fait à », signatures (électroniques ou manuscrites) et cachet restent dans les vues Blade. Le titre et les articles viennent du modèle.
- **Texte d'origine** : il est écrit dans `ModelesActes::origine()` (version 0). Le rendu des 26 documents de démonstration (13 contrats et leurs attestations) a été comparé avant et après la modification : il est identique au caractère près.
- **Versions** : table `modeles_actes`, où chaque version est immuable. La restauration et le retour à l'origine créent une nouvelle version. Chaque enregistrement est tracé dans le journal d'audit (`parametres`).
- **Instantané** : l'acte (`App\Support\Actes`) contient le texte rendu et la version du modèle. Un contrat envoyé pour signature garde donc le texte de son époque, même si le modèle change ensuite. Les instantanés antérieurs sont complétés avec le modèle en vigueur.
- **Comparaison** : différence par lignes puis par mots (« mot + espace »), avec une ligne de contexte autour des passages modifiés.
- **Aperçu** : sur un vrai contrat du type concerné, fidèle au PDF. La page d'aperçu d'un document propose un lien « Modifier le modèle » aux administrateurs.
- Tests : `tests/Feature/Modeles` (10). Captures 103 à 106.

## Après la phase 6 — Réservation de salle sur une période (23/12/2026)

Choix validés :
- créneau au choix, appliqué à chaque jour ;
- case « Inclure le samedi et le dimanche » (non cochée par défaut) ;
- en cas de conflit, rien n'est réservé et les jours pris sont listés ;
- une facture pour toute la période.

- **Une ligne par jour, reliées par un groupe** (colonne `reservations_salles.groupe`, UUID ; null pour un jour isolé). Le planning, la détection des chevauchements, le forfait mensuel et les statistiques fonctionnent donc sans changement. Une période d'un seul jour (après exclusion du week-end) n'a pas de groupe.
- **Tout ou rien** : `SallesReunion::reserverPeriode()` verrouille la salle, vérifie tous les jours, puis lève `PeriodeIndisponible` avec la liste des jours pris :
  - à l'accueil, chaque jour pris est cité avec son client ;
  - sur le portail, seules les dates sont citées (`datesSeules()`).
  Les autres règles s'appliquent à la période : salle fermée, créneau déjà commencé le premier jour, horizon de 90 jours sur le dernier jour, capacité, 31 jours au plus (`citywork.salles.periode_max_jours`).
- **Forfait** : les demi-journées incluses sont consommées dans l'ordre des jours, mois par mois (`tarifPeriode()`). L'aperçu du tiroir et la réservation utilisent le même calcul.
- **Facturation** : facturer un jour d'une période facture tous ses jours payants non facturés. La facture compte une ligne par jour, et sa période va du premier au dernier jour facturé. Les jours inclus au forfait (0 TND) ne figurent pas sur la facture, comme pour un jour isolé. « Facturer les réservations passées » ne facture une période qu'une fois, en entier, dès son premier jour passé.
- **Annulation** :
  - à l'accueil, toute la période (jours non facturés) ou un seul jour ;
  - sur le portail, toute la période, mais seulement pour les jours qui commencent dans plus de 24 h.
- **Liste** : une ligne par période (« Du … au … · n jours »), grâce à un `MIN(id)` groupé par `COALESCE(groupe, id)` sous les mêmes filtres. Le compteur « À facturer » compte une période pour une réservation.
- **Corrections au passage** :
  - Le libellé « demi-journée(s) incluse(s) déduite(s) » des factures de salle s'imprimait avec sa syntaxe de pluriel brute (« {1}… |[2,*]… »). Il passe maintenant par `trans_choice`. Les factures déjà émises restent inchangées, puisqu'elles sont immuables.
  - Le composant `x-ui.field` attend le nom du champ en erreur, mais 8 écrans lui passaient le message : les erreurs de ces formulaires ne s'affichaient pas, par exemple « déjà réservée par … » dans le tiroir des salles. C'est corrigé partout.
- Tests : `tests/Feature/Salles/ReservationPeriodeTest.php` (8). Captures 107 à 110.

## Après la phase 6 — Mémoire de règlement avant la facture (23/12/2026)

Choix validés :
- toutes les pièces passent par le mémoire, avec un réglage pour revenir à la facture directe ;
- la facture est éditée par un bouton, dès le premier règlement ;
- la facture est datée du jour de son édition ;
- le mémoire suit le circuit d'une facture (relances, rapprochement, portail, impayés) ;
- l'état de facturation et l'export comptable ne retiennent que les factures.

- **Une seule ligne `factures`, deux natures.** La colonne `nature` vaut `memoire` ou `facture`. `memoire_numero` et `memoire_date` gardent la référence du mémoire. Les règlements, les relances, le rapprochement, le portail, les statistiques et l'unicité « un abonnement par client et par mois » (`mois_actif`) restent donc valables sans duplication. `numero` porte le numéro en cours : MR-… puis FA-….
- **Numérotation** : la séquence `memoire` (préfixe MR) est distincte. La facture reçoit son numéro FA à l'édition, dans la même transaction, ce qui garde la suite FA sans trou ni doublon. Un mémoire annulé ne consomme aucun numéro FA.
- **Immuabilité** : un mémoire est immuable comme une facture. Seule la transition mémoire → facture (`EditerFacture`) peut changer le numéro, la nature, la date, l'échéance et les coordonnées figées (`Facture::EDITION`). L'échéance reste celle du mémoire, ou devient la date de la facture si elle est déjà passée.
- **Annulation** : un mémoire sans règlement s'annule sans avoir (`AnnulerMemoire`), avec un motif conservé sur la pièce. `EmettreAvoir` refuse un mémoire.
- **Réglage** : `centre.facturation_memoire` (null : `config('citywork.facturation.memoire')`, vrai par défaut). `EmettreFacture` le lit, et tous les émetteurs (abonnements, devis, salles) passent par elle. Les tests existants tournent en facturation directe (`phpunit.xml`), et le mode mémoire a ses propres tests.
- **Textes** : titre « Mémoire de règlement N° … », « Adressé à », tampons et statuts au masculin (« Réglé », « Annulé »), relances avec un texte propre au mémoire, badge « Mémoire » dans les listes, filtre « Mémoires et factures ». Le rapprochement reconnaît le numéro MR même après l'édition de la facture.
- **Tableau de bord** : « Facturé du mois » et les compteurs de la liste comptent toutes les pièces émises (mémoires compris), comme indicateur d'activité. Le chiffre d'affaires comptable reste celui de l'état de facturation.
- Tests : `tests/Feature/Facturation/MemoireReglementTest.php` (7). Captures 111 à 115.

## Après la phase 6 — Facturation à l'avance (23/12/2026)

Choix validés :
- une seule pièce pour plusieurs mois, avec une ligne par mois ;
- la facturation est proposée à tout moment (fiche client, liste des contrats, bouton de chaque réservation de salle) et à la création (nouveau client, renouvellement, réservation de salle) ;
- une réservation de salle facturée ne s'annule qu'après correction de la pièce (règle existante).

- **Table `facture_mois`** (facture, client, mois, mois_actif ; index unique client + mois_actif). Elle remplace `factures.mois_actif` comme référence de l'unicité « une pièce d'abonnement par client et par mois », que la pièce couvre un mois ou plusieurs. La migration reprend les pièces existantes. `factures.mois` et `mois_fin` donnent le premier et le dernier mois, affichés « 2027-04 → 2027-06 » dans les listes et l'état de facturation. `factures.mois_actif` (premier mois) et son index sont conservés.
- **`FacturerAbonnements::facturerPeriode()`** vérifie que les mois sont dans le contrat, puis, dans la transaction, qu'aucun n'est déjà couvert : `lockForUpdate`, et l'index unique en dernier rempart. Un refus lève `MoisDejaFactures`, qui nomme les mois. `facturer()` (un mois) passe par la même méthode. Le libellé des lignes et le prix (prix mensuel effectif) sont inchangés.
- **Annulation** : `Facture::libererMois()` vide `mois_actif` sur la pièce et sur tous ses mois (avoir ou annulation d'un mémoire).
- **Création et renouvellement** : la pièce est émise dans la même transaction que le client. Au renouvellement, elle est émise après le nouveau contrat : un refus est signalé sans annuler le renouvellement.
- **Salles** : la case « Facturer maintenant » appelle `SallesReunion::facturer()` sur le premier jour payant, ce qui facture toute la période.
- Tests : `tests/Feature/Facturation/FacturationAvanceTest.php` (6). Le test d'unicité d'abonnement attend désormais `MoisDejaFactures`, et l'index unique de `facture_mois` est vérifié. Captures 116 à 118.

## Après la phase 6 — Statut de facturation des réservations (23/12/2026)

Choix validés :
- un mémoire de règlement laisse la réservation « À facturer » et s'affiche à côté ;
- le mémoire est émis par défaut à la réservation (case cochée d'office) ;
- pour les bureaux, le statut s'affiche dans la liste des réservations.

- **Affichage commun** : `factures/partials/statut-facturation` affiche les badges suivants :
  - « À facturer » s'il reste quelque chose à émettre, ou si la seule pièce est un mémoire ;
  - MR-… (info) et FA-… (primaire), cliquables ;
  - les pièces annulées, grisées et barrées.
- **Bureaux** : `BureauIndex::facturationReservations()` traite les réservations sous contrat qui ne sont pas terminées. Il cherche dans `facture_mois` la pièce du mois de référence (mois courant, ou premier mois d'une réservation à venir), en une requête pour toute la page. Une réservation hors contrat n'a pas de prix et ne montre donc pas de statut de facturation.
- **Coché d'office** : la case est cochée pour une réservation de salle (et ne s'affiche que si elle est payante et que l'utilisateur peut facturer). Elle l'est aussi pour la création d'un contrat dès qu'un bureau est choisi, et pour le renouvellement d'un contrat avec bureau.
- Tests : `StatutFacturationReservationTest` (2). Le test d'annulation d'une période de salle décoche la case. Captures 119 et 120.

## Après la phase 6 — Facture électronique El Fatoora (23/12/2026)

Sources : spécifications techniques El Fatoora (schémas TEIF 1.8.8/1.8.9, guide d'implémentation v2.0, web service v4/v5, spécifications de signature fournisseur v3.0) et politique de signature TTN fournies par l'utilisateur.

Choix validés :
- **compte TTN** : pas encore ; tout fonctionne en **mode simulation** (TTN imité), puis test et production en saisissant les accès ;
- **certificat** : inconnu ; signature automatique si un `.p12`/`.pfx` est configuré, sinon téléchargement du XML, signature à la clé USB et import du fichier signé ;
- **envoi** : automatique à l'émission (file d'attente) et bouton « Envoyer / Renvoyer à TTN » ;
- **identifiant manquant** : la pièce reste « À compléter » avec un lien vers la fiche client, et part dès que le MF ou la CIN est saisi ;
- **périmètre** : factures et avoirs seulement, jamais les mémoires de règlement.

Mise en œuvre :
- **Suivi** : table `factures_electroniques` (une ligne par facture ou avoir), enum `StatutElFatoora`, service `App\Services\ElFatoora\ElFatoora` (planifier, préparer, envoyer, consulter, importer le XML signé), job `EnvoyerElFatoora`, commande `citywork:elfatoora`. Les appels sont accrochés à `EmettreFacture` (hors mémoire), `EditerFacture` et `EmettreAvoir`, après validation de la transaction. En simulation l'envoi est synchrone, sinon il passe par la file.
- **TEIF** : codes I-11/I-12, I-31/I-32/I-36, I-62/I-64, I-1601 (timbre, taux 0) et I-1602 (TVA), I-176/I-180/I-181/I-182 avec montant en lettres (`MontantEnLettres`). L'avoir cite la facture (I-89) et sa référence TTN (I-88). Les identifiants sont normalisés : MF sur 13 caractères (`1234567ABM000`), CIN sur 8 chiffres, carte de séjour sur 9.
- **Schéma** : les XSD TTN sont en XSD 1.1, que libxml ne lit pas. Une copie XSD 1.0 (`resources/elfatoora/teif-1.8.9-xsd10.xsd`) retire les assertions ; elles sont reprises en PHP (`Identifiant`). L'exemple officiel est valide avec cette copie.
- **Signature** : XAdES-B enveloppée écrite à la main (DOM + C14N exclusive + OpenSSL), Id `SigFrs`, références `r-id-frs` (document hors signatures et `RefTtnVal`) et `xades-SigFrs`. SigningCertificateV2 (SHA-1 + IssuerSerialV2 DER) et SignaturePolicyIdentifier : OID `urn:2.16.788.1.2.1.3`, empreinte SHA-256 du PDF de la politique vérifiée. La vérification (`XadesSignataire::verifier`) valide la signature de l'exemple officiel TTN et rejette un exemplaire modifié ; IssuerSerialV2 et CertDigest sont identiques à ceux de l'exemple.
- **Simulation** : certificat RSA 2048 auto-signé généré une fois dans `storage/app/private/elfatoora/` (avec `resources/elfatoora/openssl.cnf`, nécessaire sous Windows). Une réponse de type TTN est produite : `RefTtnVal` (référence de 27 chiffres commençant par 9, date I-37, QR PNG) avant la signature.
- **Web service** : SOAP `saveEfact` / `consultEfact`. La réponse de dépôt et le format des accusés de rejet ne sont pas documentés : leur lecture est tolérante et la réponse brute est conservée, à confirmer avec l'accès de test TTN. Le dépôt SFTP n'est pas retenu.
- **Interface** : page « El Fatoora » (configuration, filtres par statut, actions), carte sur la fiche facture, badge TTN dans la liste des factures, QR code et mention TTN sur le PDF et le Word.
- **À confirmer avec TTN / ANCE** :
  - l'URL du service de test ;
  - le format des réponses ;
  - la délivrance du certificat en fichier `.p12` ou seulement sur clé (ID-Trust, DigiGo) ;
  - une éventuelle homologation de la signature intégrée.
- Le matricule du centre de démonstration (`1234567/A/M/000`) n'est pas au format TEIF : il faut saisir le vrai matricule sur 13 caractères.
- Tests : `tests/Feature/ElFatoora` (12).

## Après la phase 6 — Avis d'échéance (24/12/2026)

Choix validés :
- **nature** : appel du montant avant la période, document non comptable (ni facture ni mémoire, pas de règlement) ;
- **émission** : par lot et envoi automatique par e-mail N jours avant le mois ;
- **numérotation** : `AE-AAAA-NNNN`.

Mise en œuvre :
- Table `avis_echeance` : montants et coordonnées figés comme sur une facture, `cle_active` unique (client:mois) vidée à l'annulation. Compteur `document_sequences` de type `avis` (colonne sur 12 caractères).
- **Service** `AvisEcheances` :
  - `aEmettre` reprend la sélection de « Facturer les abonnements » (un contrat par client, mois non couvert par `facture_mois`) et exclut les clients déjà avisés ;
  - `emettre` contrôle sous verrou que le mois n'est ni facturé ni avisé ;
  - la période est ramenée aux bornes du contrat, le montant est le mois plein, comme la facture qui suivra.
- **Échéance** : 1er du mois si l'avis est émis avant, sinon date d'émission + `echeance_jours` (15).
- **Envoi** : `EnvoyerAvisEcheance` (file d'attente, 3 essais) avec `AvisEcheanceMail` (PDF joint, RIB du centre s'il est renseigné). L'adresse est celle de la fiche client au moment de l'envoi. Sans adresse : « Sans e-mail ».
- **Automatique** : commande `citywork:avis-echeance`, quotidienne à 7 h. À partir de N jours avant le 1er du mois suivant, elle émet les avis manquants et envoie ceux qui ne sont pas partis. Elle repasse chaque jour : un contrat créé entre-temps reçoit son avis. Réglages `centre.avis_automatique` et `centre.avis_jours_avant` (null : valeurs de `config/citywork.php`).
- **Lien avec la facture** : rien n'est stocké. La pièce du mois est retrouvée par `facture_mois` (client, mois), en une requête par page.
- **Portail** : avis en cours seulement (pas les annulés), scope `RestreintAuPortail` et `AvisEcheancePolicy`.
- **Rapprochement** : un numéro AE cité dans le libellé donne les points « numéro » (+5) à la pièce du même client et du même mois.
- Tests : `tests/Feature/Avis/AvisEcheanceTest.php` (10).

## Après la phase 6 — Droits par utilisateur (24/12/2026)

- **Choix** : « rôle + ajustements » (le rôle reste le point de départ, la grille ajoute ou retire des droits pour un utilisateur) et « par action sensible ».
- **Modèle** : droits ajoutés = permissions directes Spatie ; droits retirés = `users.permissions_retirees` (JSON). Spatie ne sait pas retirer à un utilisateur un droit de son rôle : `User::hasPermissionTo` est surchargé, ce qui couvre la Gate (`can`, policies, `@can`), le middleware `permission:` et la navigation.
- **Nouveaux droits** (11) : `clients.supprimer`, `contrats.signature`, `salles.gerer`, `factures.annuler`, `devis.gerer`, `avis.gerer`, `elfatoora.envoyer`, `reglements.supprimer`, `comptabilite.exporter`, `charte.gerer`, `modeles.gerer`. Chaque rôle garde **exactement les accès d'avant** : l'admin reçoit tout ; le comptable reçoit `reglements.supprimer` et `comptabilite.exporter`, qu'il avait déjà via `reglements.gerer` et `exports.voir`. La migration `2026_12_24_000300` relance `RolesAndPermissionsSeeder` (idempotent) : rien à faire au déploiement.
- **Changement de rôle** : les ajustements sont effacés (on repart des droits du nouveau rôle), pour éviter des droits hérités incohérents.
- **Garde-fous** : pas de retrait de son propre droit « Gérer les utilisateurs » ; il reste toujours un autre compte actif qui l'a (règle aussi appliquée à la désactivation et au changement de rôle, à la place de « dernier administrateur »).
- **Audit** : « Droits ajustés » (rôle, ajoutés, retirés) et « Droits du rôle rétablis » dans le journal `utilisateurs`.

## Après la phase 6 — Services à facturer (24/12/2026)

- **Choix** : « consommations puis facture », TVA 19 % partout, saisie par l'accueil et la facturation.
- **Tables** `services` (catalogue, prix HT en millimes, actif) et `consommations` (client, service, date, quantité entière, libellé/unité/prix figés, `facture_id` nul tant qu'elle est à facturer).
- **Regroupement** : une ligne de facture par service et par prix, quantités additionnées, période du … au … dans le libellé (`facture_lignes.quantite` est entière : pas de quantité décimale).
- **Rattachement** : dans la transaction de la pièce d'abonnement (`FacturerAbonnements::facturerPeriode`), les consommations du client datées au plus tard du jour sont verrouillées (`lockForUpdate`), ajoutées en lignes puis rattachées : une consommation ne peut pas être facturée deux fois. Les factures de salle et de devis n'en prennent pas.
- **Facture « Services »** : nouveau `TypeFacture::Services` pour « Facturer maintenant » ; hors abonnement, ne bloque pas la pièce du mois.
- **Annulation** : `Facture::libererMois()` (appelée par l'avoir et l'annulation du mémoire) libère aussi les consommations.
- **Avis d'échéance** : ils n'annoncent que l'abonnement ; les consommations du mois s'ajoutent à la pièce.
- **Droits** (3 nouveaux) : `services.voir` (admin, accueil, comptable), `consommations.saisir` (admin, accueil), `services.gerer` (admin). La migration relance le seeder des rôles.
- **Démonstration** : `ServicesSeeder` (8 services : impression N&B et couleur, photocopie, numérisation, nettoyage, pause café, plateau déjeuner, envoi recommandé) et quelques consommations à facturer.

## Après la phase 6 — Annulation des réservations avec ou sans frais (24/12/2026)

- **Choix** : frais selon le préavis (gratuit avant, % du montant HT après), facturés comme un service, pièce déjà émise annulée si elle n'est pas réglée, annulation aussi depuis le portail avec les frais affichés.
- **Montant de référence** : salle = montant HT des jours annulés (demi-journées incluses au forfait comptées à zéro) ; bureau = un mois du prix effectif du contrat (une réservation hors contrat n'a pas de prix : zéro, frais saisis à la main). Défauts : salle 24 h / 50 %, bureau 7 j / 100 % ; réglables (`centre.annulation`, JSON ; `CITYWORK_ANNULATION_*`). Le préavis salle remplace `salles.delai_annulation_heures` sur le portail.
- **Portail** : le client peut désormais annuler jusqu'au début du créneau (avant : 24 h avant, sinon refus) ; les frais s'appliquent au-delà du préavis.
- **Frais** : consommation du service système « Frais d’annulation » (désactivé, donc absent de la saisie), libellé figé « Frais d’annulation – Salle Carthage, 11/03/2027 (matin) ».
- **Pièces** : `AnnulerMemoire` ou `EmettreAvoir` (motif « Annulation de la réservation ») dans la même transaction ; les autres jours d'une période restés réservés redeviennent « à facturer ». Pièce réglée (même partiellement) : refus. Accueil sans droit « Annuler une facture » : refus si une pièce doit être annulée.
- **Contrats** : nouveau statut `annule` (état « Annulé »), exclu de la facturation (`aFacturer`, avis d'échéance), du forfait des salles, du contrat courant et de la facturation à l'avance ; visible dans l'historique des contrats. Seul un contrat pas encore commencé s'annule ; un contrat commencé relève de la résiliation (préavis d'un mois, hors périmètre).
- **Bureaux** : « Annuler » (avec frais) pour une réservation à venir, « Libérer » pour une réservation commencée.
- `SallesReunion::annulerPeriode` est remplacée par `Annulations::annulerSalle` (accueil et portail).

## Après la phase 6 — Retenue à la source (24/12/2026)

- **Choix** : taux proposés + montant modifiable ; n° de certificat et suivi « certificat à recevoir » ; mode à part en comptabilité, au compte État.
- **Stockage** : un règlement de mode `retenue` (il réduit le reste à payer comme les autres), avec `rs_taux` (centièmes de %), `rs_base` (`ttc` ou `tva`), `numero` (n° du certificat) et `certificat_recu_le`. Montant libre : taux nul.
- **Base** : TTC hors timbre (HT + TVA), ou TVA seule ; arrondi au millime demi-supérieur (`Money::percent`). Taux réglables dans `centre.retenues` (JSON, centièmes de %), défauts dans `config/citywork.php`.
- **Certificat** : un n° saisi avec le règlement vaut réception à la date du règlement ; sinon « Certificat reçu » (n° obligatoire, date entre le règlement et aujourd'hui) depuis la page Retenues à la source (droit Règlements). Consultation : droit Journaux (admin, comptable).
- **Comptabilité** : nouveau journal `OD` et compte `retenues` (4353) dans le plan réglable. Le journal de caisse liste la retenue dans son propre mode ; elle n'entre ni dans les effets à encaisser ni dans le rapprochement.
- Hors périmètre : déclaration mensuelle des retenues, export dédié des certificats.

## Après la phase 6 — Période de location sur les pièces (24/12/2026)

- La désignation des lignes d'abonnement (facture, mémoire de règlement, avis d'échéance) indique la période de location du mois facturé, ex. `Bureau privé duo – 2027-01 – Période : du 01/01/2027 au 31/01/2027`, et non plus la durée du contrat. Premier et dernier mois bornés par le contrat (ex. du 15/01 au 31/01).
- `periode_du` / `periode_au` de la pièce couvrent les mois facturés (état de facturation, portail, El Fatoora).
- **Prorata** : mois incomplet (début ou fin de contrat en cours de mois) facturé prix mensuel × jours loués ÷ jours réels du mois, arrondi au millime ; mention « (prorata 17/31 jours) » dans la désignation.
- **Renouvellement en cours de mois** : la pièce du mois (toujours une seule par client et par mois) porte une ligne par contrat, chacune au prorata et à son prix (ancien prix, puis nouveau prix majoré). Contrats annulés exclus ; un chevauchement éventuel n'est jamais facturé deux fois. L'avis d'échéance reprend les mêmes lignes (colonne `lignes`, JSON) ; l'aperçu de la facturation à l'avance aussi.
- Les pièces déjà émises restent inchangées (immuables) ; seule une nouvelle pièce, ou un avoir suivi d'une nouvelle facture, porte la nouvelle mention.

## Après la phase 6 — Rubrique Paramètres (24/12/2026)

- **Une page à onglets** (`/parametres`, ancienne « Fiche du centre » toujours servie à `/parametres/centre`) : Centre, Facturation, Contrats, Réservations, Avis et relances, Trésorerie, E-mail et El Fatoora ; la Charte, les Modèles de documents et le Plan comptable (réglages de l'export comptable, ouverts par `?reglages=1`) partagent la même barre d'onglets. Un seul formulaire, un seul « Enregistrer » ; l'onglet contenant une erreur est signalé et ouvert.
- **Menu** : une entrée « Paramètres » remplace Fiche du centre, Charte et Modèles ; la charte et les modèles restent dans le menu pour un utilisateur qui a ces droits sans le droit Paramètres.
- **Nouveaux réglages** (auparavant figés dans `config/citywork.php`) : TVA, timbre, délai de paiement, validité des devis, série des comptes clients, alerte de renouvellement, préavis, ville, signature électronique (lien, code, essais), horaires des salles, horizon et durée maximale, heure des avis, relances (automatique, intervalle, heure).
- **Mécanisme** : `centre.parametres` (JSON) ; `Parametres::appliquer()` remplace les clés de configuration au démarrage (requêtes, commandes, tâches planifiées) et avant chaque tâche en file d'attente ; sans valeur enregistrée, la configuration s'applique. Le reste du code lit toujours `config('citywork.…')`.
- **Effet** : seulement sur les pièces et calculs à venir (une pièce garde son taux de TVA et son timbre). Changer la série des comptes clients ne renumérote pas les comptes existants. L'export Sage utilise désormais la série réglée (au lieu de « 411 » en dur).
- **Hors interface** : identifiants SMTP, TTN et certificat (secrets dans `.env`), affichés seulement sous forme d'état.

## Après la phase 6 — Résiliation et dépôt de garantie (24/12/2026)

- **Caution selon la formule** : `formules.caution_mois` (0 à 12). Le dépôt (`depots_garantie`) est créé à la création d'un contrat (événement `created` du modèle). Il est repris par le contrat renouvelé (`precedent_id`) : un seul dépôt ouvert par client. Le montant est modifiable, mais jamais en dessous de ce qui est déjà encaissé.
- **Mouvements** (`depot_mouvements`) : encaissement, imputation (lien vers le règlement créé, mode `caution`), remboursement et trop-perçu. Ce qui est détenu = encaissé − imputé − remboursé. Le mode « Dépôt de garantie » n'est pas proposé à la saisie manuelle des règlements.
- **Résiliation** (`ResilierContrat`) : statut `resilie`, `date_fin` = sortie et `date_fin_initiale` conservée. Le contrat reste « en cours » jusqu'à la sortie (listes, tableau de bord, facturation) et n'est plus renouvelable. Les occupations sont coupées à la sortie, ou supprimées si elles commencent après.
- **Pièces touchées** : la part d'abonnement attendue est recalculée avec la nouvelle date de fin (prorata) et comparée à la part d'abonnement de la pièce (hors services). Sans règlement, la pièce est annulée (avoir total ou mémoire annulé) et les mois jusqu'à la sortie sont refacturés. Avec règlement, un **avoir partiel** (une ligne, TVA de la facture, sans timbre) est émis. Il alimente `factures.montant_credite` : reste = net − réglé − crédité, et l'excédent va dans `avoirs.a_rembourser`. Les mois après la sortie sont libérés (`mois_actif` vidé). Les avis d'échéance devenus faux sont annulés. Une facture qui a un avoir partiel ne peut plus être annulée (`avoirs.facture_id` est unique). Un avoir reste immuable, sauf sa date de remboursement.
- **Solde** : possible seulement si aucun contrat ne court au-delà d'aujourd'hui. Ordre : frais de remise en état (service système « Remise en état », facturé tout de suite), imputation sur les impayés du plus ancien au plus récent, remboursement du reste, puis remboursement des trop-perçus. Le dépôt passe ensuite à « soldé » et un reçu PDF est produit.
- **Portail** : demande avec une date comprise entre la fin du préavis et la fin du contrat. Statut `demandee`, puis `effectuee` (le centre valide, la date reste modifiable) ou `refusee` (motif affiché au client, qui peut refaire une demande). Une sortie anticipée (avant le préavis) n'est possible que côté centre, avec un avertissement.
- **Droits** : résilier exige « Contrats : gérer » et « Factures : gérer ». La caution exige « Règlements : gérer », et le solde exige en plus « Factures : gérer ». La liste est visible avec « Journaux : voir ».
- **Comptabilité** : encaissement 512/53 → 165 ; remboursement 165 → 512/53 ; trop-perçu 411 → 512/53 ; imputation OD 165 → 411.

## Après la phase 6 — Dossier de domiciliation (25/12/2026)

- **Catalogue** `pieces_types` (réglable dans Paramètres → Dossier, 7 pièces par défaut) : pour (tous, morale, physique), obligatoire, validité en mois, ordre, actif. Une pièce déjà déposée ne se supprime pas du catalogue : on cesse de la demander.
- **Client** : nouvelle colonne `personne` (morale par défaut) et `dossier_relance_le`.
- **Pièces** `dossier_pieces` : fichier sur le disque privé (`dossiers/{client}/{uuid}.ext`, PDF, JPG, PNG ou WEBP), date de délivrance, date de validité, statut (en attente, validée, refusée), qui a déposé et qui a validé. Une pièce du centre est validée d'office ; une pièce du client attend. Une nouvelle pièce du client remplace celle qui attendait encore. Une pièce validée n'est jamais supprimée : la plus récente validée fait foi.
- **État** (`Dossiers::etat`) calculé à la volée, sans colonne dénormalisée : la règle reste juste quand le catalogue ou les dates changent. Un dossier est complet quand chaque pièce obligatoire a une version validée et non expirée ; « expire bientôt » ne bloque pas. Le catalogue et la liste des formules de domiciliation sont lus une fois par requête (service `scoped`).
- **Clients concernés** : ceux qui ont un contrat de domiciliation (règle existante `Formule::estDomiciliation`) en cours ou à venir. Les autres clients peuvent avoir un dossier, mais il est facultatif.
- **Attestation** : `ContratPolicy::attestation` renvoie un refus motivé pour une domiciliation dont le dossier est incomplet. Le menu affiche alors l'entrée grisée, et le portail renvoie vers Mon dossier.
- **Fichiers** : servis par un contrôleur avec policy (le personnel qui voit les clients, ou le client lui-même par le scope du portail), avec `nosniff` et une CSP `sandbox`. Chaque consultation est journalisée.
- **Relances** : manuelle, ou automatique quotidienne si activée (délai réglable, 15 jours par défaut). L'e-mail liste les pièces manquantes (obligatoires), refusées, expirées ou bientôt expirées, avec un lien vers le portail.
- **Droits** : nouveau droit `dossiers.gerer` (admin et accueil) ; la consultation suit « Clients : voir ».

## Après la phase 6 — Courrier numérisé et avis SMS / WhatsApp (25/12/2026)

Choix validés : simulation par défaut avec connecteurs prêts ; numérisation d'office ou à la demande ; préférences par client ; facturation selon la formule.

- **Connecteurs** : `App\Services\Mobile\Messager` choisit le connecteur par canal (`config/citywork.php` → `mobile`). Twilio (API REST Messages, SMS et `whatsapp:`), WhatsApp Cloud API de Meta (message **modèle**, seul autorisé hors de la fenêtre de 24 h ouverte par le client ; le texte de l'avis passe en paramètre du modèle) et passerelle SMS HTTP générique pour un opérateur tunisien (champs configurables). Aucun SDK : appels HTTP simples, testés avec `Http::fake()`.
- **Consentement** : SMS et WhatsApp ne partent que si le client a un mobile valide **et** un accord daté (`notif_consentement_le`), saisi par l'accueil ou coché par le client sur le portail. Les changements de préférences sont tracés au journal d'audit.
- **Envoi** : l'e-mail reste la notification Laravel existante (`CourrierRecu`, variante « scan disponible ») ; SMS et WhatsApp passent par le job `EnvoyerAvisMobile` (file d'attente, un seul essai pour éviter les doublons de SMS). Tous les envois sont inscrits dans `envois_notifications` avec le résultat ; un échec se renvoie depuis le journal.
- **Numérisation** : `scan_statut` sur le courrier (`demande`, `fait`), fichiers dans `courrier_fichiers` (plusieurs pages). Le scan est facturé **une fois par pli**, à la première numérisation, par une consommation du service « Numérisation de courrier » (créé par la migration, 2,000 TND HT) sauf si la formule l'inclut (`formules.numerisation_incluse`, cochée pour « Domiciliation Premium »). Retirer un scan supprime la consommation tant qu'elle n'est pas facturée ; ensuite le retrait est refusé.
- **Sécurité** : fichiers sur le disque privé, servis par contrôleur avec `nosniff` et CSP `sandbox` ; le portail ne trouve que les scans de ses propres plis (portée `RestreintAuPortail` via le courrier).

## Après la phase 6 — Paiement en ligne (25/12/2026)

Choix validés : simulation par défaut avec connecteurs Konnect, Flouci et ClicToPay ; factures, mémoires et avis ; portail et lien dans les e-mails ; frais à la charge du centre.

- **Vérification côté serveur** : ni la redirection du client ni le contenu d'un webhook ne valent preuve. Seule la référence sert à retrouver le paiement ; son état est relu par l'API du prestataire (`verifier`). La finalisation verrouille la ligne du paiement : un retour et un webhook simultanés ne créent qu'un règlement.
- **Montant** : toujours le reste exact (pas de partiel en ligne) ; le règlement passe par `EnregistrerReglement` (mêmes contrôles que la saisie : jamais plus que le reste). Encaissé ≠ attendu ou trop-perçu ⇒ « À vérifier » avec le motif ; le règlement est limité au reste.
- **Avis d'échéance** : la pièce du mois n'est créée qu'au paiement confirmé (pas de mémoire numéroté pour un clic abandonné).
- **Lien sans connexion** : URL signée temporaire (Laravel `temporarySignedRoute`), page publique sans donnée sensible (numéro, raison sociale, montant) ; le bouton envoie un POST sur la même URL signée, protégé CSRF. Webhooks exclus du CSRF, limités en débit.
- **API** : Flouci v2 vérifiée sur docs.flouci.com (Bearer `public:private`, millimes, `verify_payment`). Konnect : `init-payment` (payUrl, paymentRef) et lecture `/payments/{ref}` ; ClicToPay : `register.do` / `getOrderStatusExtended.do` (orderStatus 2 = payé, devise 788). Les champs Konnect et ClicToPay seront à confirmer avec la documentation remise à l'ouverture du compte marchand (URL de préproduction réglable dans `.env`).
- **Comptabilité** : compte d'attente 5118 (prestataire) et frais 627, ajoutés au plan modifiable de l'export comptable.

## Après la phase 6 — Carnets flex (25/12/2026)

Choix validés : journées de coworking et demi-journées de salle ; facture à l'achat, carnet actif au paiement ; pointage par l'accueil et réservation sur le portail ; journées perdues à l'expiration, prolongation possible.

- **Facturation** : nouveau type de pièce « Carnet flex », émis par `EmettreFacture` (mémoire ou facture selon le réglage). L'activation se branche sur `Facture::recalculer()` (statut Payée), donc tout mode de paiement l'active : saisie, rapprochement, paiement en ligne. L'annulation passe par `libererMois()` (avoir ou annulation du mémoire), comme les consommations de services.
- **Soldes** : jamais stockés ; lus sur les passages non annulés (`withSum`). Les passages sont créés sous verrou du client : deux pointages simultanés ne consomment pas deux fois la même journée. Une journée par client et par jour ; le carnet qui expire le premier est consommé d'abord.
- **Salles** : le tarif d'une réservation déduit d'abord le forfait de la formule (mensuel), puis le crédit des carnets valables à la date (colonne `demi_journees_carnet`, passage de type « salle » lié à la réservation). L'annulation d'une réservation, quel que soit le chemin (accueil, portail, annulation avec frais), rend le crédit via un événement du modèle.
- **Validité** : du jour d'activation à la veille du même jour N mois plus tard. Un carnet offert s'active à la vente et n'a pas de pièce (droit « Gérer les carnets flex »).
- **Droits** : `flex.pointer` (accueil et admin : pointer, réserver, annuler une journée), `flex.gerer` (admin : modèles, carnet offert, prolongation) ; la vente demande le droit de facturation. Le comptable consulte la page sans pointer.
- **Hypothèses** : pas de remboursement des journées non utilisées ; un carnet annulé garde l'historique de ses passages ; les demi-journées de salle déjà prises sur un carnet annulé restent acquises (réservation inchangée).

## Après la phase 6 — Contrat de résiliation (25/12/2026)

Choix validés : document de résiliation seul (sans récapitulatif financier), bloc de signatures à imprimer, accessible sur la fiche du contrat et sur le portail.

- **Nouveau type d'acte** `resiliation` (« Contrat de résiliation »), modifiable et versionné comme le contrat et l'attestation. Texte d'origine en six articles : objet, initiative et date d'effet, préavis, obligations de sortie, sommes dues, litiges. Champs propres : `date_demande`, `date_sortie`, `fin_initiale`, `initiative` (« du Client » / « du Centre »), `motif`, et `domiciliation` pour adapter les obligations de sortie (transfert du siège ou restitution du bureau).
- **« Automatiquement »** : le document n'est pas stocké ; il est disponible dès que le statut du contrat est « Résilié » (droit `resiliation` de la ContratPolicy = contrat résilié + droit de voir le contrat), et il est rendu à la demande avec le modèle en vigueur. Il est daté du jour de la résiliation (`resilie_le`) ; le contrat y figure avec sa période d'origine (`date_fin_initiale`).
- **Aperçu du modèle** : tous les contrats sont proposés, les résiliés d'abord ; pour un contrat non résilié, les dates de résiliation sont simulées.
- Le texte d'origine reste à faire valider par un juriste, comme les autres actes.

## Après la phase 6 — Suppression d'une pièce émise par erreur (25/12/2026)

Choix validés : seule la dernière pièce de la série peut être supprimée ; confirmation par le mot de passe de l'administrateur et le mot « erreur ».

- **Exception encadrée à l'immuabilité** (§ 4 du cahier des charges) : la suppression rend le numéro (`Numerotation::rendre`, compteur verrouillé), la série reste donc sans trou ni doublon. Les modèles `Facture` et `Avoir` interdisent toujours `delete()` ; seule l'action `SupprimerPiece` supprime, par requête directe, dans une transaction.
- **Réservée au rôle Admin** (`FacturePolicy::supprimer`), pas à un droit attribuable : c'est une opération exceptionnelle.
- **Conditions** : dernier numéro de la série (et, pour une facture éditée d'un mémoire, dernier numéro des mémoires aussi) ; aucun règlement ; El Fatoora non reçue (statuts envoyée, validée ou erreur exclus : en cas d'erreur technique, TTN a pu recevoir la pièce) ; aucune relance envoyée ou en file ; aucun paiement en ligne payé ou à vérifier ; carnets non activés ni utilisés ; pas d'avoir partiel de résiliation (il a modifié la caution).
- **Avoir supprimé** : la facture redevient à payer et reprend ses mois et ses consommations. Pour retrouver ces dernières, l'annulation garde désormais la trace de la pièce (`consommations.facture_annulee_id`, migration `2026_12_25_000500`). Les annulations faites avant cette migration n'ont pas cette trace.
- **Confirmation** : mot de passe courant (`current_password`) et mot « erreur » (casse et espaces ignorés), limité à 5 essais par minute. Journal d'audit : événement `deleted` du journal `factures`, avec le numéro, le client et le montant.
- En pratique, quand El Fatoora est actif, une facture est transmise dès son émission et ne peut plus être supprimée. La suppression sert donc surtout aux mémoires de règlement et aux pièces encore à signer ou à compléter.

## Après la phase 6 — Sauvegardes automatiques et manuelles (25/12/2026)

Choix validés : destinations PC (téléchargement), Google Drive, stockage S3 compatible, SFTP/FTP et cloud ; contenu base + fichiers ; archives chiffrées ; restauration par procédure documentée (commande serveur), pas depuis l'interface.

- **Aucun paquet ajouté** (Composer installe mal sur ce poste) : ZIP AES-256 par l'extension zip (libzip), SFTP/FTP/FTPS par l'extension curl (libssh2), S3 par une signature AWS V4 écrite à la main sur le client HTTP de Laravel, Google Drive / Dropbox / OneDrive par leurs API REST (OAuth 2, envoi par morceaux). Tous les appels HTTP passent par `Http`, donc testables avec `Http::fake`.
- **« Cloud »** compris comme Google Drive, Dropbox et OneDrive (les trois services grand public), en plus du stockage S3 (OVHcloud, Scaleway, Backblaze, Wasabi, Amazon).
- **Clé APP_KEY dans l'archive** (réglable, activé par défaut) : le `.env` n'est pas sauvegardé, comme convenu, mais sans APP_KEY les colonnes chiffrées (CIN, matricules, coordonnées figées des factures, réglages chiffrés) sont illisibles après une restauration sur un autre serveur. La clé est protégée par le chiffrement de l'archive.
- **Mot de passe des archives** : obligatoire avant toute sauvegarde, gardé chiffré par APP_KEY. Changer le mot de passe ne touche pas aux archives déjà faites, qui gardent l'ancien : il faut le noter.
- **PC** : un serveur ne peut pas écrire sur un PC ; le PC vient chercher la dernière archive (jeton haché en SHA-256, affiché une seule fois, script PowerShell planifié, contrôle d'empreinte). Le téléchargement manuel reste possible depuis la page.
- **Identifiants des destinations** chiffrés (`encrypted:array`) ; secrets jamais réaffichés (champ vide = inchangé) ; connexion OAuth protégée par un état chiffré et un nonce de session.
- **Planification** : `citywork:sauvegarder --auto` toutes les 15 minutes, qui ne sauvegarde qu'à l'échéance passée (quotidienne ou hebdomadaire, heure de Tunis). Une seule sauvegarde à la fois (verrou de cache).
- **mysqldump** : `--single-transaction` sans `--routines` (l'application n'a pas de procédures stockées, et ce droit manque souvent à l'utilisateur de la base). Les identifiants passent par un fichier d'options temporaire, effacé après la commande.
- **Restauration** : commande `citywork:restaurer` (mot de passe, confirmation, maintenance, fichiers actuels mis de côté). Testée sur la base de test avec un vrai export de la base de dev.
- `citywork:diagnostic` prend en compte la dernière sauvegarde de l'application.

## Après la phase 6 — Prospects et visites (25/12/2026)

Choix validés : saisie par l'accueil, formulaire public et import Excel ; agenda des visites avec confirmation et rappel ; étapes en colonnes avec tâches de relance ; conversion prospect → client + devis, source conservée.

- **Devis adressé à un prospect** : `devis.client_id` devient nullable et `devis.prospect_id` est ajouté, plutôt que de créer un client dès le devis. Créer le client trop tôt aurait consommé un numéro de compte 411 et rempli la liste des clients de contacts qui ne signeront pas. Le document du devis prend alors les coordonnées du prospect. Un tel devis ne se convertit pas en facture (refus dans `ConvertirDevis` et dans la policy) tant que le prospect n'est pas devenu client ; la conversion en client rattache ses devis au nouveau client.
- **Conversion = création de client habituelle** : « Convertir en client » ouvre le tiroir de création des clients prérempli (coordonnées, formule et période du dernier devis, à défaut celles souhaitées). Le prospect passe « Gagné » dans la même transaction que la création du client. On garde ainsi une seule façon de créer un client (compte 411, contrat, bureau, facturation immédiate).
- **Étapes** : cinq colonnes de travail et deux issues. Les actions font avancer le prospect sans jamais le faire reculer (planifier une visite → Visite prévue, compte rendu → Visite faite, devis → Devis envoyé, appel ou e-mail noté → Contacté). Le glisser-déposer reste libre entre colonnes ouvertes. « Perdu » demande un motif (liste fixe, utilisée par les statistiques) et clôt les tâches ; un prospect perdu peut être rouvert.
- **Doublons** : même e-mail, ou mêmes 8 derniers chiffres du téléphone, parmi les prospects en cours. La saisie est refusée avec le nom du prospect existant ; le formulaire public ajoute la demande à l'historique du prospect existant ; l'import marque la ligne « Déjà connu ».
- **Formulaire public sans captcha externe** : champ piège, délai minimal de 3 s, 5 demandes par heure et par IP, consentement obligatoire (adresse IP gardée comme trace du consentement). Un robot reçoit le même message de remerciement, sans rien enregistrer. Pas de reCAPTCHA, pour n'envoyer aucune donnée à un tiers.
- **Visites** : pas de refus en cas de chevauchement du conseiller, seulement un avertissement (deux visites peuvent se suivre ou se faire ensemble). Heures saisies et affichées à l'heure de Tunis. Les e-mails portent une invitation iCalendar (REQUEST, ou CANCEL à l'annulation, même UID) pour que l'agenda du prospect se mette à jour. Le rappel de la veille n'est envoyé qu'une fois par visite et repart si la visite est déplacée. Un échec d'envoi n'empêche pas d'enregistrer la visite.
- **Taux de conversion** = gagnés ÷ (gagnés + perdus) sur les prospects reçus dans la période ; les prospects en cours ne comptent pas encore, pour ne pas faire baisser le taux des sources récentes.
- **Droit** `prospects.gerer` (accueil et admin) ; créer un devis ou un client garde ses propres droits (l'accueil prépare le prospect, l'administrateur fait le devis et la conversion).

## Après la phase 6 — Double authentification obligatoire (26/12/2026)

Choix validés : obligatoire pour l'administrateur et le comptable ; délai de 7 jours puis blocage ; réinitialisation par l'administrateur. Puis, à la demande : **obligatoire seulement si l'administrateur coche la case dans la fiche de l'utilisateur** (`users.deux_facteurs_obligatoire`, décochée par défaut) ; sinon elle reste facultative comme avant. Cocher ou décocher remet le délai à zéro et est tracé dans le journal d'audit.

- **Délai à partir de la première connexion où elle est exigée** (`users.deux_facteurs_exige_le`, posé par le middleware), et non à partir de la date où la case est cochée : la personne a ses 7 jours pleins même si elle ne se connecte pas tout de suite.
- **Blocage par middleware** (`ExigerDeuxFacteurs`, groupe web) : seules restent permises la page Profil, la déconnexion, les routes d'activation de Fortify et la confirmation du mot de passe. Les appels Livewire sont filtrés par le nom du composant (profil seulement), pour qu'un onglet resté ouvert ou la palette de commandes ne contournent pas le blocage.
- **Désactivation impossible** pour ces rôles : on peut annuler une activation non confirmée, pas retirer une double authentification active. La route Fortify `DELETE /user/two-factor-authentication` est refusée aussi.
- **Réinitialisation par l'administrateur** : mot de passe de l'administrateur (5 essais par minute), journal d'audit, et réactivation exigée dès la connexion suivante (le délai de 7 jours n'est pas redonné). Pas sur son propre compte : un administrateur qui perd téléphone et codes de secours passe par un second administrateur, ou par une intervention sur le serveur.

## Après la phase 6 — Demandes et incidents (26/12/2026)

Choix validés : création depuis le portail et par l'accueil ; priorité et délai cible par catégorie ; suivi par e-mail et sur le portail ; intervention facturable via les services.

- **Tables** `demande_categories` (priorité, délai en heures, service proposé, active), `demandes` (statut, échéance calculée à la création, attribution, dates de prise en charge, résolution et fermeture, note, consommation liée) et `demande_messages` (du client, du personnel ou interne). Neuf catégories par défaut créées par la migration.
- **Échéance figée à la création** (date + délai de la catégorie) et recalculée à la réouverture ; changer le délai d'une catégorie ne touche pas les demandes en cours.
- **« Attente client » suspend le retard** : la demande reste ouverte mais n'est plus comptée en retard ; un message du client la remet « en cours ».
- **Facturation par les consommations** (module Services) plutôt qu'une facture directe : l'intervention rejoint la prochaine facture du client avec ses autres services, et reste modifiable tant qu'elle n'est pas facturée. Option réservée au droit « Saisir des consommations ».
- **Isolation du portail** : `Demande` utilise `RestreintAuPortail` ; les messages internes ne sont jamais chargés côté portail. Limite de 10 demandes par heure et par compte client.
- **E-mails en file d'attente**, sans bloquer l'action si l'envoi échoue (erreur journalisée). Destinataire côté client : l'e-mail du client, sinon ses comptes du portail ; côté centre : la personne chargée de la demande, sinon l'e-mail du centre.
- **Référence `DM-AAAA-NNNN`** dérivée de l'identifiant : pas de numérotation légale à garantir pour ces demandes, donc pas de table de séquence.

## Après la phase 6 — Registre des visiteurs (27/12/2026)

Choix validés : saisie par l'accueil et pré-annonce par le client sur le portail ; avis au client par e-mail ou SMS ; pièce d'identité facultative chiffrée, conservation 12 mois ; badge PDF.

- **Table `visiteurs`** distincte des `visites` (visites des locaux par les prospects) : statuts annonce → présent → parti, ou annulé / non venu. `client_id` nul pour une visite du centre ; mis à nul si le client est supprimé, pour garder le registre.
- **Badge numéroté par jour** (`V-001`) plutôt que par un compteur global : le numéro reste court sur la carte ; calculé sous verrou dans la transaction de l'arrivée.
- **Avis réutilisant les canaux du courrier** (`Client::canauxAvis`, `EnvoyerAvisMobile`, journal `envoi_notifications` sans courrier lié) : un seul réglage des préférences et du consentement pour le client.
- **Données personnelles** : téléphone et pièce chiffrés (cast `encrypted`), jamais dans le journal d'audit (seul le statut y est suivi), ni dans l'export ; anonymisation (nom remplacé, champs effacés) par la tâche quotidienne après la durée de conservation, tracée dans le journal.
- **Clôture automatique** : une annonce non honorée la veille passe « Non venu » ; un visiteur resté « présent » d'un jour précédent est marqué parti (départ non pointé), pour que le compteur des présents reste juste.
- **Portail** : onglets de navigation sur deux lignes sur grand écran (dix onglets), défilement horizontal sur mobile avec l'onglet actif centré.

## Après la phase 6 — Avenants aux contrats (27/12/2026)

Choix validés : prix, bureau, formule et services, date de fin et autres clauses ; date d'effet avec prorata ; document numéroté et signature électronique ; portail en consultation (et signature).

- **Une nouvelle période plutôt qu'une modification sur place** quand l'avenant touche la facturation ou le bureau et prend effet après le début : l'ancien contrat s'arrête la veille (statut `modifie`, compté « en cours » jusqu'à sa fin comme un contrat résilié) et un nouveau contrat lié (`precedent_id`, `issu_avenant_id`) porte les nouvelles conditions. La facturation au prorata (`lignesDuMois`, déjà capable de plusieurs contrats dans un mois), le report du dépôt de garantie et l'historique fonctionnent sans code spécifique, et les factures émises gardent leur contrat d'origine. Prolongation, raccourcissement, clause seule, ou effet dès le premier jour : modification sur place.
- **Numérotation par chaîne** : `avenants.contrat_origine_id` (premier contrat avant toute scission) + numéro unique ; un renouvellement ouvre une nouvelle chaîne (avenant n° 1 au nouveau contrat). Un seul avenant en cours par contrat.
- **Instantané « avant »** (formule, prix, bureau, fin, services) enregistré avec l'avenant : le document reste juste après application, et le texte envoyé pour signature est figé comme pour le contrat.
- **Application à la signature** : la signature électronique (`signatures_contrats.avenant_id`) réutilise tout le circuit du contrat (lien, code, PDF scellé, preuve). Si l'application échoue au moment de signer (bureau pris entre-temps), l'avenant reste « Signé, à appliquer » avec le motif, pour ne pas perdre la signature.
- **Services mensuels** (`contrat_services`) : une ligne par service et par mois sur la facture d'abonnement, au prorata des mêmes jours que la redevance ; quantité prise en compte dans les avis d'échéance, la facturation à l'avance et la simulation de résiliation. Repris au renouvellement sans majoration (la majoration de la formule ne vise que la redevance).
- **Changement de formule** : le prix négocié tombe (règle existante) sauf nouvelle redevance saisie ; une formule sans bureau libère le bureau.
- **Mois déjà facturés** : simple avertissement, jamais de modification automatique des pièces émises (immutabilité) ; la régularisation reste une décision du centre (avoir ou facture complémentaire).
- **Attestation de domiciliation** : période complète de la chaîne (début d'origine → fin de la dernière période), même après plusieurs avenants.

## Après la phase 6 — Tableau de bord de direction (26/12/2026)

Choix validés : revenu récurrent, répartition du CA, trésorerie et impayés, occupation et commercial ; objectifs mensuels ; revenus seuls (le module Dépenses a ajouté ensuite l'onglet « Résultat ») ; rapport PDF, envoi mensuel par e-mail et export Excel.

- **CA HT = factures émises**, à leur date, hors factures annulées, moins les avoirs partiels à la date de l'avoir. Les mémoires de règlement ne sont pas du CA : leur total est affiché à part. L'état de facturation, lui, liste les factures sans déduire les avoirs partiels : les deux totaux peuvent différer de ce montant.
- **Classement des lignes figé à l'émission** (`facture_lignes.activite`, `formule_id`) : renommer une formule ne change pas l'historique. La migration classe les lignes existantes d'après leur désignation et leur contrat. Un avoir partiel diminue l'activité de la première ligne de sa facture, pour que la répartition retombe toujours sur le CA.
- **Comparaison à la même date** l'an dernier : un mois en cours n'est pas comparé à un mois complet.
- **Revenu récurrent** : prix mensuel HT des contrats en cours et services mensuels, par client. Un contrat non renouvelé à sa fin est un départ, un retour compte comme un nouveau client. Un contrat sans prix négocié suit le prix actuel de sa formule : changer ce prix modifie aussi les mois passés.
- **Taux de renouvellement** : renouvelés ÷ contrats arrivés à leur fin sur 12 mois (résiliés et expirés compris, avenants exclus).
- **Impayés à une date passée** : reconstitués en ignorant les règlements et avoirs postérieurs ; une pièce annulée depuis n'y figure plus.
- **Encaissements attendus** : à l'échéance, sans supposer de renouvellement (prudent) ; les retards sont à part. La **projection de CA**, elle, suppose les contrats renouvelés : réalisé + revenu récurrent + moyenne des autres ventes, pour chaque mois restant.
- **Occupation des salles** : demi-journées réservées ÷ demi-journées du lundi au samedi (aucun jour de fermeture n'est réglé dans l'application).
- **Mêmes données partout** : la page, le PDF et l'Excel lisent `RapportDirection` ; la page ne calcule que l'onglet affiché.
- **Envoi mensuel** désactivé par défaut. Un seul message pour tous les destinataires ; un envoi manqué est rattrapé jusqu'au 7 du mois ; journal dans `rapports_envois` (adresses chiffrées).
- **Couleurs des séries** fixes et contrôlées pour le daltonisme, indépendantes de la charte ; chaque graphique a son tableau de valeurs.

## Après la phase 6 — Dépenses et fournisseurs (26/12/2026)

Choix validés : factures fournisseurs avec échéance et paiements partiels ; dépenses récurrentes, justificatifs, budgets par catégorie, retenue à la source ; liens avec la direction, l'export comptable, le rapprochement et le journal de caisse ; droits admin et comptable.

- **Une seule table `depenses`**, avec ou sans fournisseur : un achat en espèces est une dépense enregistrée déjà payée, en une étape. La pièce interne `DP-…` vient de l'identifiant (pas de numérotation légale pour un achat) ; le même n° de facture est refusé deux fois pour un fournisseur.
- **Montants** : saisie du HT ou du total payé, la TVA absorbant l'arrondi pour retomber sur le total. Le coût retenu est le HT + timbre, plus la TVA quand elle n'est pas déductible.
- **Plusieurs taux de TVA** sur une facture : une ligne HT par taux (`depenses.lignes_tva`). La TVA est calculée sur le HT total de chaque taux ; « Autre » garde la TVA écrite sur la facture. Les totaux de la dépense restent la référence pour les paiements et la comptabilité. Les dépenses récurrentes gardent un seul taux, à détailler au moment de confirmer.
- **Déclaration TEJ** : le cahier des charges de juin 2024 (V2) est remplacé par celui de **septembre 2026** (jibaya.tn) ; codes, taux légaux et schémas XSD viennent de cette version (`config/tej.php`, `resources/tej`). Une balise en trop dans le fichier officiel `TEJISOPaysDevises.xsd` a été retirée (voir `resources/tej/LISEZMOI.md`).
  - La retenue est **prévue** sur la dépense (case, nature, taux) et **opérée au paiement** : le mois déclaré est celui du paiement. Le fournisseur porte une retenue habituelle, reprise par les récurrences et par le rapprochement d'un débit net.
  - Un certificat par retenue (référence `RS-NNNNNN`), une opération par taux de TVA ; l'écart d'arrondi va sur la plus grosse ligne ; le timbre est exclu. Une retenue sur la TVA est une taxe additionnelle `RSTVA25`.
  - Le fichier (acte 0) est contrôlé avec le XSD avant d'être enregistré, chiffré. Après un dépôt marqué, seules les différences partent en rectificative (acte 1 : ajouts, modifications, annulations) ; un changement de téléphone ou d'adresse n'en demande pas.
  - Hors du fichier : non-résidents et devises, à saisir sur TEJ. Le dépôt lui-même se fait à la main, la plateforme n'offrant pas d'envoi automatique dans ce cahier des charges.
  - `citywork:tej` prépare le mois écoulé dès le 1er (pour compter les paiements du dernier jour), prévient une fois, et rappelle le 25 si rien n'est déposé. Le message ne joint pas le fichier (matricules, CIN).
- **Retenue à la source** : un paiement particulier qui solde la dépense sans sortie d'argent, à reverser à l'État (compte `432`). Les taux proposés sont ceux de `citywork.retenues`, **à confirmer avec le comptable**. L'attestation PDF est informative : le certificat officiel passe par la plateforme TEJ, dont le numéro peut être noté.
- **Dépenses récurrentes** : préparées en brouillon (`citywork:depenses`, chaque nuit) et à confirmer ; un brouillon ne compte ni dans le résultat, ni dans les budgets, ni en comptabilité. Un brouillon supprimé n'est pas reproposé ; une pause n'est pas rattrapée.
- **Comptes** : TVA collectée `4367` et déductible `4366`. Le défaut précédent (`4366` pour la TVA collectée) était faux. **Un centre qui a enregistré ses propres comptes garde sa valeur** : à vérifier dans « Comptes et journaux ». Le compte `403` (effets à payer) est à confirmer par le comptable.
- **Chèques et traites émis** : la dépense est payée à la remise ; le débit en banque est daté à part, à la main ou par le relevé.
- **Débits du relevé** : importés à côté des crédits (`releve_lignes.sens`), dont les règles ne changent pas. Seul un chèque ou une traite de même numéro et même montant est rapproché d'office ; tout le reste est une proposition à valider. Un relevé importé avant ce module n'a pas de débits.
- **Caisse** : le solde se calcule depuis le dernier comptage (compté en fin de journée), l'écart étant affiché. Il part de zéro sans comptage.
- **Résultat de direction** : CA HT − dépenses confirmées, à leur date de facture. Investissements à part ; ni amortissement, ni impôt, ni reversement de TVA. C'est un indicateur de gestion, pas un résultat comptable.

## Préparation de la mise en production (26/12/2026)

- **Paiement simulé refusé en production** : la page fictive solderait de vraies factures sans encaissement. Le paiement en ligne reste inactif tant qu'un vrai prestataire n'est pas configuré.
- **El Fatoora désactivé** dans le `.env` de production jusqu'à l'ouverture du compte TTN : en simulation, les factures réelles porteraient une référence fictive.
- **Sauvegarde du serveur** : exclut les ZIP de l'application, qui sont déjà des sauvegardes et feraient grossir chaque archive.
- **Envois de fichiers** : 64 Mo par requête (Nginx et PHP), car plusieurs justificatifs peuvent partir ensemble.
- **Diagnostic** : signale les services simulés et contrôle l'extension `curl`.

## Affichage sur téléphone (26/12/2026)

- **Largeurs contrôlées** : 390 px et 320 px, sans défilement latéral de la page. Un tableau large défile dans sa carte.
- **`<x-ui.table blocs>`** : sur téléphone, chaque ligne devient un bloc, pour garder l'état et les actions visibles (portail, paiements d'une dépense). Les listes de gestion gardent le tableau défilant.
- **Grilles** : toujours écrire `grid-cols-1` avant `sm:`/`xl:`, sinon le contenu le plus large élargit la page.
- **Contrat à signer** : la classe `acte-lecture` réduit les marges A4 sur petit écran. Le texte figé et son empreinte ne changent pas, le PDF non plus.
- **Menus déroulants** : recalés à l'ouverture quand ils dépassent d'un bord de l'écran.
