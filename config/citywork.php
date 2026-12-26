<?php

return [

    /*
    | Règles fiscales tunisiennes appliquées aux factures et devis.
    | Taux en centièmes de pour cent (1900 = 19 %), montants en millimes.
    */
    'tva_basis_points' => 1900,
    'timbre_millimes' => 1000,

    // Échéance des factures (jours après la date d'émission).
    'echeance_jours' => 15,

    // Mémoire de règlement (MR-…) avant la facture, par défaut ; réglable dans la fiche du centre.
    'facturation' => [
        'memoire' => (bool) env('CITYWORK_FACTURATION_MEMOIRE', true),
    ],

    /*
     * Facture électronique El Fatoora (Tunisie TradeNet). Mode « simulation » : tout le circuit
     * (XML TEIF, signature XAdES avec un certificat de simulation, envoi, validation, QR code) sans
     * compte TTN ; « test » et « production » utilisent le web service SOAP de TTN.
     */
    'elfatoora' => [
        'actif' => (bool) env('ELFATOORA_ACTIF', true),
        'mode' => env('ELFATOORA_MODE', 'simulation'), // simulation | test | production
        'version' => '1.8.9',
        'wsdl' => env('ELFATOORA_WSDL', 'https://elfatoora.tn/ElfatouraServices/EfactService?wsdl'),
        'endpoint' => env('ELFATOORA_ENDPOINT'), // si le WSDL annonce une autre adresse
        'login' => env('ELFATOORA_LOGIN'),
        'password' => env('ELFATOORA_PASSWORD'),
        // Certificat de signature (.p12 / .pfx, ANCE). Sans certificat : signature hors application (clé USB) puis import.
        'certificat' => env('ELFATOORA_CERTIFICAT'),
        'certificat_mot_de_passe' => env('ELFATOORA_CERTIFICAT_MOT_DE_PASSE'),
        'role_signataire' => env('ELFATOORA_ROLE_SIGNATAIRE', 'Fournisseur'),
        'politique' => [
            'oid' => 'urn:2.16.788.1.2.1.3',
            'description' => 'Politique de Signature Electronique de Tunisie TradeNet',
            'empreinte' => 'ZKLu5TojntPu+bUfZyjaEDvkYsAh7eyyV+Hf8nUSQEE=', // SHA-256 du PDF de la politique (en vigueur au 30/06/2025)
            'uri' => 'https://www.tradenet.com.tn/Politique_Signature_Electronique_Tunisie_TradeNet.pdf',
        ],
        'consultation_minutes' => (int) env('ELFATOORA_CONSULTATION_MINUTES', 5),
        'tentatives_max' => (int) env('ELFATOORA_TENTATIVES_MAX', 5),
    ],

    // Avis d'échéance (AE-…) : émis et envoyés automatiquement N jours avant le mois
    // d'abonnement (commande citywork:avis-echeance, chaque jour à 7 h). Valeurs par défaut,
    // réglables dans la fiche du centre.
    'avis' => [
        'automatique' => (bool) env('CITYWORK_AVIS_AUTO', true),
        'jours_avant' => (int) env('CITYWORK_AVIS_JOURS', 10),
        'heure' => env('CITYWORK_AVIS_HEURE', '07:00'),
    ],

    // Validité des devis (jours).
    'devis_validite_jours' => 30,

    // Série des comptes comptables clients.
    'compte_client_prefixe' => '411',

    // Série des comptes comptables fournisseurs.
    'compte_fournisseur_prefixe' => '401',

    // Retard d'un chèque non encaissé (jours), valeur par défaut des paramètres du centre.
    'cheque_retard_jours' => 10,

    // Alerte de renouvellement des contrats (jours).
    'alerte_renouvellement_jours' => 30,

    // Ville indiquée dans « Fait à … » et tribunaux compétents des contrats.
    'ville' => 'Tunis',

    // Préavis de résiliation des contrats (mois).
    'preavis_mois' => 1,

    // Paiement en ligne. « simulation » : page de paiement fictive pour tester le parcours.
    // Connecteurs : konnect, flouci, clictopay. Les frais du prestataire sont à la charge
    // du centre : estimés ici (pourcentage en centièmes de %, fixe en millimes) et passés en
    // charge (compte 627) dans l'export comptable.
    'paiement' => [
        'actif' => false,
        'lien_emails' => true,
        'validite_lien_jours' => 30,
        'prestataire' => env('CITYWORK_PAIEMENT_DRIVER', 'simulation'),
        'frais' => [
            'pourcent' => (int) env('CITYWORK_PAIEMENT_FRAIS_POURCENT', 0), // 150 = 1,50 %
            'fixe' => (int) env('CITYWORK_PAIEMENT_FRAIS_FIXE', 0), // millimes
        ],
        'konnect' => [
            'url' => env('KONNECT_URL', 'https://api.konnect.network/api/v2'), // préproduction : https://api.preprod.konnect.network/api/v2
            'api_key' => env('KONNECT_API_KEY'),
            'wallet_id' => env('KONNECT_WALLET_ID'),
            'moyens' => ['bank_card', 'wallet', 'e-DINAR'],
        ],
        'flouci' => [
            'url' => env('FLOUCI_URL', 'https://developers.flouci.com/api/v2'),
            'public' => env('FLOUCI_PUBLIC_KEY'),
            'private' => env('FLOUCI_PRIVATE_KEY'),
            'accept_card' => true,
        ],
        'clictopay' => [
            'url' => env('CLICTOPAY_URL', 'https://test.clictopay.com/payment/rest'), // production : https://ipay.clictopay.com/payment/rest
            'utilisateur' => env('CLICTOPAY_USER'),
            'mot_de_passe' => env('CLICTOPAY_PASSWORD'),
        ],
    ],

    // Avis par SMS et WhatsApp (courrier reçu, scan disponible). « simulation » : rien n'est
    // envoyé, le message est journalisé. Connecteurs : twilio, http (passerelle SMS d'un
    // opérateur) pour les SMS ; meta (WhatsApp Cloud API) ou twilio pour WhatsApp.
    'mobile' => [
        'sms' => env('CITYWORK_SMS_DRIVER', 'simulation'),
        'whatsapp' => env('CITYWORK_WHATSAPP_DRIVER', 'simulation'),
        'indicatif' => '+216',
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'sms_from' => env('TWILIO_SMS_FROM'),
            'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
        ],
        'meta' => [
            'token' => env('WHATSAPP_TOKEN'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'version' => env('WHATSAPP_API_VERSION', 'v21.0'),
            // Message hors fenêtre de 24 h : modèle approuvé par Meta, avec un paramètre (le texte).
            'template' => env('WHATSAPP_TEMPLATE', 'avis_courrier'),
            'langue' => env('WHATSAPP_TEMPLATE_LANG', 'fr'),
        ],
        'http' => [
            'url' => env('SMS_HTTP_URL'),
            'methode' => env('SMS_HTTP_METHOD', 'POST'),
            'token' => env('SMS_HTTP_TOKEN'), // envoyé en « Authorization: Bearer »
            'expediteur' => env('SMS_HTTP_SENDER', 'CITYWORK'),
            'champ_destinataire' => env('SMS_HTTP_FIELD_TO', 'to'),
            'champ_message' => env('SMS_HTTP_FIELD_TEXT', 'message'),
            'champ_expediteur' => env('SMS_HTTP_FIELD_FROM', 'from'),
        ],
    ],

    // Dossier de domiciliation : alerte avant l'expiration d'une pièce (jours), relance
    // automatique quotidienne du client (pièces manquantes, refusées ou à renouveler) et
    // délai minimal entre deux relances. Fichiers : PDF ou image, 10 Mo au plus.
    'dossier' => [
        'alerte_jours' => 30,
        'relance_automatique' => false,
        'relance_jours' => 15,
        'taille_max_ko' => 10240,
    ],

    // Relances : délai minimal entre deux relances d'une même facture (jours) et envoi
    // automatique quotidien (commande citywork:relances, planifiée à 8 h si activée).
    'relances' => [
        'intervalle_jours' => (int) env('CITYWORK_RELANCES_INTERVALLE', 7),
        'automatique' => (bool) env('CITYWORK_RELANCES_AUTO', false),
        'heure' => env('CITYWORK_RELANCES_HEURE', '08:00'),
    ],

    // Rapport de direction (PDF) du mois écoulé, envoyé au début du mois aux destinataires
    // (Paramètres → Direction).
    'direction' => [
        'rapport_actif' => false,
        'heure' => '08:00',
        'destinataires' => [],
    ],

    // Modèles de facture disponibles.
    'modeles_facture' => ['classique', 'moderne', 'sobre'],

    /*
    | Export comptable : plan de comptes tunisien standard (modifiable sur la page
    | Export comptable). Les comptes clients sont ceux de chaque client (série 411).
    */
    'comptabilite' => [
        'comptes' => [
            'ventes' => '706',        // Prestations de services
            'tva' => '4367',          // TVA collectée
            'tva_deductible' => '4366', // TVA déductible sur les dépenses
            'fournisseurs' => '401',  // Fournisseurs (dépense sans fiche fournisseur)
            'effets_a_payer' => '403', // Traites acceptées, pas encore débitées
            'retenues_operees' => '432', // État, retenues à la source opérées sur les fournisseurs
            'timbre' => '4371',       // Droit de timbre à reverser
            'banque' => '532',        // Banque
            'caisse' => '54',         // Caisse
            'cheques' => '5111',      // Chèques à encaisser
            'effets' => '4131',       // Effets à recevoir (traites)
            'retenues' => '4353',     // État, retenues à la source (subies)
            'cautions' => '165',      // Dépôts et cautionnements reçus
            'en_ligne' => '5118',     // Paiements en ligne à recevoir du prestataire
            'frais_bancaires' => '627', // Services bancaires (frais du prestataire de paiement)
        ],
        'journaux' => [
            'ventes' => 'VT',
            'achats' => 'AC',
            'banque' => 'BQ',
            'caisse' => 'CA',
            'od' => 'OD',             // Opérations diverses (retenues à la source)
        ],
        // Chèques et traites : compte d'attente à la réception, banque à l'encaissement.
        'comptes_attente' => true,
    ],

    /*
    | Salles de réunion : horaires des demi-journées et délai d'annulation sur le portail.
    */
    'flex' => [
        'places' => 20, // journées flex par jour (0 : sans limite)
        'rappel_jours' => 15, // rappel au client avant l'expiration d'un carnet entamé
    ],

    'salles' => [
        'horaires' => [
            'matin' => ['08:00', '13:00'],
            'apres_midi' => ['14:00', '19:00'],
        ],
        'delai_annulation_heures' => 24,
        'horizon_jours' => 90, // réservation possible jusqu'à J+90
        'periode_max_jours' => 31, // réservation « du … au … » : 31 jours au plus
    ],

    /*
    | Retenue à la source : taux proposés à la saisie (en %), sur le TTC hors timbre ou
    | sur la TVA. Réglables dans la fiche du centre.
    */
    'retenues' => [
        'ttc' => [1, 1.5, 3, 10, 15],
        'tva' => [25],
    ],

    /*
    | Annulation des réservations : gratuite si le préavis est respecté, sinon frais en %
    | du montant HT (salle : montant de la réservation ; bureau : un mois du prix du contrat).
    | Réglable dans la fiche du centre.
    */
    'annulation' => [
        'salle_heures' => (int) env('CITYWORK_ANNULATION_SALLE_HEURES', 24), // ancien salles.delai_annulation_heures
        'salle_taux' => (int) env('CITYWORK_ANNULATION_SALLE_TAUX', 50),
        'bureau_jours' => (int) env('CITYWORK_ANNULATION_BUREAU_JOURS', 7),
        'bureau_taux' => (int) env('CITYWORK_ANNULATION_BUREAU_TAUX', 100),
    ],

    /*
    | Signature électronique des contrats : validité du lien, du code, tentatives.
    */
    'signature' => [
        'lien_jours' => 14,
        'code_minutes' => 10,
        'code_tentatives' => 5,
        'code_delai_secondes' => 60, // entre deux envois de code
    ],

    /*
    | Sauvegardes : dossier du script serveur (deploy/sauvegarder.sh), contrôlé par
    | citywork:diagnostic, et outils MySQL des sauvegardes de l'application (Paramètres →
    | Sauvegardes ; chemin complet s'ils ne sont pas dans le PATH).
    */
    // Double authentification obligatoire (administrateur, comptable) : délai d'activation.
    'securite' => [
        'deux_facteurs_delai_jours' => (int) env('CITYWORK_2FA_DELAI_JOURS', 7),
    ],

    // Prospects et visites : rappel la veille (heure de Tunis), formulaire public.
    'visiteurs' => [
        // Durée de conservation des fiches avant anonymisation (mois).
        'conservation_mois' => (int) env('CITYWORK_VISITEURS_CONSERVATION_MOIS', 12),
    ],

    'prospects' => [
        'heure_rappel' => env('CITYWORK_RAPPEL_VISITES', '10:00'),
        'formulaire' => (bool) env('CITYWORK_FORMULAIRE_PUBLIC', true),
        'visite_heures' => ['debut' => '08:30', 'fin' => '18:00'],
    ],

    'sauvegardes' => [
        'dossier' => env('CITYWORK_SAUVEGARDES'),
        'mysqldump' => env('CITYWORK_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('CITYWORK_MYSQL', 'mysql'),
    ],
];
