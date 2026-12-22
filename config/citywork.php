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

    // Validité des devis (jours).
    'devis_validite_jours' => 30,

    // Série des comptes comptables clients.
    'compte_client_prefixe' => '411',

    // Retard d'un chèque non encaissé (jours), valeur par défaut des paramètres du centre.
    'cheque_retard_jours' => 10,

    // Alerte de renouvellement des contrats (jours).
    'alerte_renouvellement_jours' => 30,

    // Ville indiquée dans « Fait à … » et tribunaux compétents des contrats.
    'ville' => 'Tunis',

    // Préavis de résiliation des contrats (mois).
    'preavis_mois' => 1,

    // Modèles de facture disponibles.
    'modeles_facture' => ['classique', 'moderne', 'sobre'],
];
