# CITYWORK — Application Laravel

> Source : « Prompt Claude Code – Application Laravel CITYWORK.docx ». Réaliser le plan phase par phase (section 10).

## 1. Rôle et objectif
Tu es un développeur Laravel senior et un designer produit. Tu construis CITYWORK, une application web de gestion et de facturation pour un centre de domiciliation d'entreprises et espace de coworking en Tunisie. Elle remplace un prototype HTML fonctionnel : s'il est présent dans `docs/prototype/citywork.html`, lis-le comme référence fonctionnelle, et reproduis les règles de gestion décrites ci-dessous. Livre une application complète, testée, sécurisée, avec un design moderne et chaleureux adapté à un coworking.

Travaille par phases (section 10), fais un commit à chaque phase, lance les tests avant de passer à la suivante et documente tes choix dans `docs/DECISIONS.md`. Pose au maximum 5 questions groupées au début ; sinon fais des hypothèses raisonnables et note-les.

## 2. Contexte métier
- Pays : Tunisie. Devise TND (dinar, 3 décimales). TVA 19 %. Droit de timbre : 1,000 TND ajouté à chaque facture. Fuseau Africa/Tunis, langue français, dates jj/mm/aaaa, montants `1 234,567 TND`.
- Activités : domiciliation d'entreprises (adresse et gestion du courrier), location de bureaux privés, coworking flex, salles de réunion (formules facturées à la journée).
- Clients : entreprises ou personnes physiques identifiées par matricule fiscal ou CIN, avec un compte comptable client de la série 411 (ex. 411001).
- Utilisateurs : administrateur, accueil, comptable et clients (portail).

## 3. Stack technique
- Laravel (dernière version stable), PHP 8.3+, MySQL 8 ou PostgreSQL, Redis (cache et files), Vite.
- Front : Livewire 3 + Alpine.js + Tailwind CSS, composants Blade réutilisables. Pas de SPA lourde.
- Authentification : Laravel Breeze/Fortify (Livewire), vérification d'e-mail, double authentification optionnelle pour admin et comptable.
- Packages : spatie/laravel-permission (rôles), spatie/laravel-activitylog (audit), barryvdh/laravel-dompdf (PDF), phpoffice/phpword (Word .docx), maatwebsite/excel (exports .xlsx, import .xls/.xlsx/.csv), Pest, Larastan, Pint.
- Environnement : Laravel Sail/Docker, `.env.example`, seeders de démonstration, GitHub Actions (tests et lint).

## 4. Règles transverses
- Montants stockés en millimes (entiers) avec un cast `Money` dédié, jamais de nombre flottant. TVA calculée sur le total HT de la facture, arrondie au millime (demi-supérieur).
- Numérotation sans trou ni doublon via une table `document_sequences` (type, année, dernier numéro) avec `lockForUpdate` dans une transaction : factures `FA-AAAA-NNNN`, devis `DV-AAAA-NNNN`, avoirs `AV-AAAA-NNNN`. Compte client : prochain numéro libre de la série `411NNN`, modifiable à la main mais unique.
- Une facture émise est immuable (ni modification ni suppression) ; les corrections passent par un avoir.
- Données personnelles (CIN, matricule) chiffrées au repos (cast `encrypted`), actions sensibles tracées dans le journal d'audit.
- Validation par Form Requests, autorisation par Policies, pas de requêtes N+1, pagination partout, écritures sensibles dans des transactions.
- Interface, e-mails et PDF en français, accessibles (WCAG AA), textes dans les fichiers de traduction.

## 5. Design et expérience
- Identité : moderne, lumineuse, chaleureuse, professionnelle. L'ambiance d'un coworking, pas celle d'un logiciel comptable austère.
- Palette : turquoise profond `#0E7C7B` (primaire), bleu nuit `#1F3A5F`, accent ambre `#F5A524`, fond gris clair `#F4F7F6`, texte `#16252B`. États : vert (payé, vide), ambre (à payer, occupé), rouge (retard). Mode sombre complet.
- Typographie : Bricolage Grotesque (titres) et Inter ou Public Sans (texte), auto-hébergées.
- Mise en page : barre latérale repliable avec icônes (Heroicons ou Lucide), en-tête avec recherche globale (palette de commandes Ctrl+K), cartes arrondies (12 à 16 px), ombres douces, espaces généreux, micro-animations discrètes (150 à 200 ms), états vides illustrés, squelettes de chargement, notifications (toasts), tiroirs (drawers) pour les formulaires rapides.
- Tableaux : tri, filtres, recherche, pagination, export, actions par ligne, badges de statut colorés.
- Plan des bureaux : grille de tuiles (une par bureau), verte quand vide, ambre quand occupé, avec occupant, période et prochaine réservation ; sélecteur de date « Situation au » ; frise (Gantt) mensuelle des occupations.
- Tableau de bord : tuiles KPI avec mini-courbes, graphiques (ApexCharts ou Chart.js) pour la facturation mensuelle, les encaissements par mode (anneau) et le taux d'occupation.
- Responsive (l'accueil travaille sur tablette ou mobile), feuille de style d'impression propre, aperçus de documents fidèles aux PDF.

## 6. Modèle de données (migrations, relations, index)
- `centre` (paramètres uniques : nom, représentant légal, matricule fiscal, adresse, téléphone, e-mail, horaires, modèle de facture par défaut, informations libres clé/valeur) ; `filiales` (nom, adresse, téléphone, e-mail).
- `formules` (nom, prix, période d'origine jour/semaine/mois/trimestre/semestre/année, majoration annuelle %, réserve un bureau oui/non).
- `clients` (raison sociale, contact, matricule fiscal/CIN, compte comptable unique, adresse, téléphone, e-mail).
- `contrats` (client, formule, début, fin, prix mensuel HT effectif, bureau, statut). Un contrat par période : le renouvellement crée un nouveau contrat et l'historique est conservé.
- `bureaux` (intitulé unique) ; `occupations` (bureau, client, contrat, du, au).
- `courriers` (client, type Lettre/Recommandé/Colis, date, statut reçu/remis, date de remise).
- `factures` (numéro, client, contrat, devis d'origine, date, échéance, période du/au, total HT, TVA, timbre, net, statut, modèle) et `facture_lignes`.
- `devis` et `devis_lignes` (validité 30 jours, statut, facture générée).
- `reglements` (facture, date, mode, référence, montant, n° chèque ou traite, banque, échéance de la traite, date de rapprochement, source manuelle ou relevé).
- `relances` (facture, niveau, date, canal, statut d'envoi) ; `releves_importes` et `releve_lignes` (traçabilité) ; `document_sequences` ; tables Spatie.

## 7. Modules fonctionnels

### 7.1 Formules
CRUD : nom, prix saisi pour une période au choix (par an : jour 365, semaine 52, mois 12, trimestre 4, semestre 2, année 1). Équivalent mensuel = prix × périodes par an ÷ 12, arrondi au millime ; la facturation est toujours mensuelle sur cet équivalent. Sélecteur d'unité d'affichage des prix. Majoration annuelle en %. Case « Réserve un bureau ». Suppression impossible si la formule est utilisée.

### 7.2 Clients et contrats
Création : raison sociale, contact, matricule fiscal ou CIN, compte comptable (proposé automatiquement, modifiable), adresse, téléphone, e-mail, formule, période (début et fin, 12 mois par défaut) et bureau (liste des bureaux libres sur la période, obligatoire si la formule réserve un bureau et qu'un bureau est libre). Fiche modifiable. Suppression interdite s'il existe des factures ou des devis ; sinon suppression en cascade du courrier et des occupations après confirmation.

Renouvellement (« Renouveler 12 mois ») : nouveau contrat qui démarre à la fin du précédent (ou aujourd'hui s'il est expiré). Si la formule a une majoration, nouveau prix = ancien prix × (1 + majoration %), cumulatif d'une année sur l'autre, sans toucher aux factures émises. Le même bureau est réservé pour la nouvelle période, ou un avertissement nomme le client en conflit (le contrat est renouvelé quand même). Changer la formule d'un client supprime son prix négocié. Liste des contrats : statut actif, expire dans N jours, expiré, alerte à 30 jours.

### 7.3 Bureaux et réservations
Nombre de bureaux illimité, intitulé unique (renommer ; supprimer seulement sans réservation). Réservation du … au … (bornes incluses), refus de tout chevauchement sur un même bureau avec un message précis (client et période) ; une réservation qui commence le lendemain de la fin d'une autre est acceptée. Vues : état occupé ou vide à une date, taux d'occupation, prochaine réservation, plan et frise. Les réservations issues d'un contrat portent l'étiquette « Contrat ». Libérer une réservation.

### 7.4 Courrier
Enregistrer une réception (client, type, date), marquer remis, filtres par statut, notification e-mail optionnelle au client.

### 7.5 Facturation
Actions « Facturer tous les abonnements du mois » et « Facturer ce client » : une seule facture d'abonnement par client et par mois (les factures issues d'un devis ne comptent pas). Ligne : `Formule – AAAA-MM – Période : du jj/mm/aaaa au jj/mm/aaaa`, montant = prix mensuel effectif du contrat. Pied de facture : Total HT, TVA 19 %, Total TTC, Droit de timbre 1,000 TND, Net à payer. Échéance = date + 15 jours. Tableau des règlements et reste à payer sur la facture.

Trois modèles au choix (réglage par défaut et sélecteur sur l'aperçu) : Classique (bleu nuit, titre souligné, en-tête de tableau plein), Moderne (bandeau turquoise, en-tête de tableau pastel), Sobre (noir, filets fins, titre espacé). L'en-tête reprend les informations du centre et du client (MF/CIN, adresse, téléphone, e-mail).

### 7.6 Devis
Création (client, formule, période) : quantité en mois, prix unitaire HT, totaux avec TVA et timbre, numéro DV-, validité 30 jours. Conversion en facture en un clic : la référence du devis s'affiche, un devis ne se convertit qu'une fois, et la facture issue d'un devis ne bloque pas la facture d'abonnement du mois. Suppression d'un devis non converti.

### 7.7 Règlements, journal, chèques et traites
- Modes : Espèces, Chèque, Virement bancaire, Carte bancaire, Traite, Autre. Saisie : mode, date, référence, montant (paiements partiels autorisés, jamais supérieur au reste). Pour un chèque ou une traite : numéro obligatoire, banque, et échéance pour la traite.
- Statut : à payer, puis partiel (« reste X »), puis payée dès que le total réglé atteint le net. Historique par facture, avec suppression d'un règlement (recalcul du statut).
- Journal de caisse : filtre par période et par mode, totaux par mode, détail (date, mode, référence, banque, facture, client, montant), export Excel (feuilles Journal et Par mode, avec le compte comptable du client).
- Chèques et traites à encaisser : règlements de mode chèque ou traite non rapprochés. Un chèque est en retard après N jours (10 par défaut, réglable) ; une traite est en retard quand son échéance est dépassée. Indicateurs, bouton « Marquer encaissé », export Excel, indicateur sur le tableau de bord.

### 7.8 Rapprochement bancaire
Import d'un relevé .xls, .xlsx ou .csv (ou collage de lignes `date;libellé;montant`). Format du relevé réel : une feuille avec les colonnes Date opération, Libellé opération, Réf. valeur, COMPTE, Débit, Crédit (dates au format Excel). Règles :
- ne garder que les crédits dont le COMPTE commence par 411 ; ignorer les débits et les autres comptes (et en afficher le nombre) ;
- mode : libellé contenant CHQ ou CHEQUE → Chèque (numéro = Réf. valeur) ; EFFET ou TRAITE → Traite ; sinon Virement bancaire ;
- chèque ou traite déjà saisi : même mode, même numéro (zéros de tête ignorés) et même montant ⇒ marquer « rapproché le jj/mm/aaaa » sans créer de règlement ;
- sinon, proposer la facture impayée la plus probable par score : numéro de facture dans le libellé +5 ; un mot de 4 lettres ou plus du nom du client +2 ; montant égal au reste à payer +3 ; COMPTE égal au compte comptable d'un client +4 (et recherche restreinte aux factures de ce client). Seuil 3, montant inférieur ou égal au reste. L'utilisateur peut changer la facture proposée ;
- doublons détectés (même date, montant et référence) ; validation ligne par ligne ou « valider toutes les suggestions » ; le règlement créé garde le mode détecté et la date du relevé.

### 7.9 Relances
Liste des impayés avec retard (échéance dépassée) et nombre de relances envoyées. Trois niveaux selon le nombre déjà envoyé : Rappel de paiement, Deuxième rappel (règlement sous 8 jours), Dernier avis (suspension possible des services, dont la domiciliation). Le montant cité est le reste à payer. Aperçu modifiable, puis envoi par e-mail (Mailable en file d'attente, journal des envois), planification quotidienne en option.

### 7.10 Documents (aperçu HTML, PDF, Word .docx, impression)
Facture (trois modèles), devis, contrat et attestation de domiciliation.
- Contrat : « Contrat de domiciliation d'entreprise » ou « Contrat de location d'espace de travail » selon la formule, avec 8 articles : objet (bureau attribué), durée, prix et majoration, paiement sous 15 jours, obligations du centre, obligations du client, résiliation avec préavis d'un mois, litiges devant les tribunaux de Tunis ; bloc de signatures.
- Attestation : certifie que la société est domiciliée au centre pendant la période du contrat, avec cachet et signature.
- Textes en modèles Blade modifiables ; prévoir la mention que les clauses doivent être validées par un juriste.

### 7.11 Exports Excel
État de facturation par période : feuille Factures (numéro, date, client, compte, période, HT, TVA, TTC, timbre, net, statut, montant réglé, reste, modes, dernier règlement, ligne de totaux) et feuille Synthèse mensuelle (nombre, HT, TVA, net, encaissé, reste).

### 7.12 Tableau de bord
Clients actifs, facturé du mois (TTC), impayés = reste à payer, courriers à remettre, contrats à renouveler (30 jours), chèques et traites à encaisser, taux d'occupation, liste des factures à régler avec bouton « Régler ».

### 7.13 Portail client
Un compte par client (invitation par e-mail), avec un accès strictement limité à ses propres données (policies et scopes globaux) : contrat et bureau, factures et PDF, règlements et reste à payer, devis, courrier à retirer, attestation de domiciliation en téléchargement.

## 8. Rôles et permissions
- Admin : tout (formules, clients, contrats, factures, règlements, paramètres, utilisateurs).
- Accueil : courrier, réservations de bureaux, consultation des clients et du tableau de bord ; pas de facturation ni de paramètres.
- Comptable : lecture complète, règlements, rapprochement, journaux, exports.
- Client : portail uniquement.
- Journal d'audit consultable par l'admin.

## 9. Qualité
Tests Pest couvrant au minimum : numérotation concurrente sans doublon ; calculs (équivalent mensuel, TVA, timbre, net) ; majoration cumulée au renouvellement ; une seule facture d'abonnement par mois ; paiements partiels et statuts ; interdiction des chevauchements et cas limite du jour adjacent ; rapprochement (scores, chèque rapproché sans nouveau règlement, zéros de tête, filtre 411, doublons) avec un fichier de relevé d'exemple dans `tests/fixtures` ; suppression de client interdite en présence de factures ; isolation des données du portail ; exports.

Seeders de démonstration réalistes (clients, bureaux, formules dont des salles de réunion à la journée, factures, règlements). README complet (installation, commandes, architecture). Pint et Larastan sans erreur.

## 10. Plan par phases
1. **Fondations** : projet, Docker/Sail, authentification, rôles, mise en page et design system (composants, thème clair et sombre), paramètres du centre.
2. **Référentiels** : formules, clients, bureaux, réservations, contrats, renouvellement, courrier.
3. **Facturation** : séquences, factures, trois modèles, timbre, règlements partiels, devis et conversion.
4. **Documents et exports** : PDF, Word, contrat, attestation, Excel.
5. **Trésorerie** : journal de caisse, chèques et traites, import et rapprochement bancaire.
6. **Relances, portail client, tableau de bord, audit**, finitions du design, accessibilité, performance.

À la fin de chaque phase : tests verts, migrations rejouables, captures d'écran des pages clés dans `docs/screens/`, résumé dans `docs/DECISIONS.md`.

## 11. Critères d'acceptation
- Un parcours complet fonctionne de bout en bout : créer un client avec un bureau, facturer le mois, enregistrer un chèque, importer le relevé, voir la facture payée et le chèque rapproché, exporter l'état de facturation.
- Aucun montant en virgule flottante, aucun numéro de document dupliqué ou manquant, aucune facture émise modifiable.
- Interface cohérente, rapide (moins de 200 ms pour les listes courantes), utilisable sur tablette et conforme au design décrit.

## 12. Points à confirmer avec moi
Hébergement (VPS ou mutualisé), serveur SMTP à utiliser, logo et charte exacts, série de comptes autre que 411, export vers un logiciel comptable, réservation des salles de réunion (phase ultérieure), signature électronique des contrats.
