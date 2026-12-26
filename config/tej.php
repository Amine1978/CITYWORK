<?php

/*
| Retenue à la source, plateforme TEJ : nature des opérations et taux légal, d'après le cahier
| des charges de septembre 2026 (§ 7.3.2.4) et TEJRSCodesOperations_v1.0.xsd.
| Taux en centièmes de %, sur le TTC hors timbre ou sur la TVA. Bénéficiaires résidents
| seulement : un non-résident ou un paiement en devise se déclare directement sur TEJ.
*/
return [
    'codes' => [
        'RS1_000001' => ['groupe' => 'loyers', 'base' => 'ttc', 'taux' => 500],
        'RS1_000002' => ['groupe' => 'loyers', 'base' => 'ttc', 'taux' => 1000],
        'RS2_000001' => ['groupe' => 'honoraires', 'base' => 'ttc', 'taux' => 1000],
        'RS2_000002' => ['groupe' => 'honoraires', 'base' => 'ttc', 'taux' => 300],
        'RS2_000003' => ['groupe' => 'honoraires', 'base' => 'ttc', 'taux' => 1000],
        'RS2_000004' => ['groupe' => 'honoraires', 'base' => 'ttc', 'taux' => 500],
        'RS2_000005' => ['groupe' => 'honoraires', 'base' => 'tva', 'taux' => 2500],
        'RS7_000001' => ['groupe' => 'achats', 'base' => 'ttc', 'taux' => 150],
        'RS7_000002' => ['groupe' => 'achats', 'base' => 'ttc', 'taux' => 100],
        'RS7_000003' => ['groupe' => 'achats', 'base' => 'ttc', 'taux' => 50],
        'RS7_000004' => ['groupe' => 'achats', 'base' => 'ttc', 'taux' => 150],
        'RS7_000005' => ['groupe' => 'achats', 'base' => 'ttc', 'taux' => 100],
        'RS7_000006' => ['groupe' => 'achats', 'base' => 'tva', 'taux' => 2500],
        'RS7_000007' => ['groupe' => 'achats', 'base' => 'ttc', 'taux' => 300],
        'RS8_000001' => ['groupe' => 'autres', 'base' => 'ttc', 'taux' => 2000],
        'RS10_000004' => ['groupe' => 'autres', 'base' => 'ttc', 'taux' => 1500],
        'RS3_000001' => ['groupe' => 'autres', 'base' => 'ttc', 'taux' => 2000],
        'RS5_000001' => ['groupe' => 'autres', 'base' => 'ttc', 'taux' => 1000],
        'RS6_000001' => ['groupe' => 'autres', 'base' => 'ttc', 'taux' => 250],
        'RS6_000002' => ['groupe' => 'autres', 'base' => 'ttc', 'taux' => 250],
    ],

    // Achats (RS7) : la retenue s'applique à partir de 1 000 D TTC (en millimes).
    'seuil_achats' => 1_000_000,

    // Préparation automatique du mois écoulé, puis rappel avant l'échéance (fin du mois).
    'heure' => env('CITYWORK_TEJ_HEURE', '06:00'),
    'jour_rappel' => 25,
];
