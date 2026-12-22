<?php

return [
    'title' => 'État de facturation du :du au :au',
    'sheets' => [
        'factures' => 'Factures',
        'synthese' => 'Synthèse mensuelle',
    ],
    'columns' => [
        'numero' => 'N° facture',
        'date' => 'Date',
        'client' => 'Client',
        'compte' => 'Compte',
        'periode' => 'Période',
        'ht' => 'Total HT',
        'tva' => 'TVA',
        'ttc' => 'Total TTC',
        'timbre' => 'Timbre',
        'net' => 'Net à payer',
        'statut' => 'Statut',
        'regle' => 'Montant réglé',
        'reste' => 'Reste à payer',
        'modes' => 'Modes de règlement',
        'dernier_reglement' => 'Dernier règlement',
        'mois' => 'Mois',
        'nombre' => 'Nombre de factures',
        'encaisse' => 'Encaissé',
    ],
    'total' => 'Total',
    'late' => 'en retard',
    'invoices_count' => '{0} Aucune facture|{1} :count facture|[2,*] :count factures',
    'cancelled_note' => '{1} :count facture annulée par avoir figure dans la liste mais n’est pas comptée dans les totaux.|[2,*] :count factures annulées par avoir figurent dans la liste mais ne sont pas comptées dans les totaux.',

    // Écran d'export.
    'export' => 'Exporter',
    'billing_title' => 'Exporter l’état de facturation',
    'billing_text' => 'Fichier Excel avec la liste des factures de la période et une synthèse par mois.',
    'from' => 'Du',
    'to' => 'Au',
    'download' => 'Télécharger le fichier Excel',
    'range_too_long' => 'La période ne peut pas dépasser 3 ans.',
];
