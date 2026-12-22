{{--
    Enveloppe des PDF (DomPDF). $vue : gabarit à inclure ; $donnees : ses variables ; $titre.
    Les gabarits gardent leur propre CSS, placé après celui-ci : les ajustements (police, marges,
    largeur) sont préfixés par « body » pour l'emporter.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $titre }}</title>
    <style>
        @page { margin: 14mm 13mm 16mm 13mm; }
        /* Les marges de @page passent par l'élément html dans DomPDF : ne pas les remettre à zéro. */
        body { margin: 0; padding: 0; background: #fff; }
        body, body .doc, body .acte { font-family: 'DejaVu Sans', sans-serif; }
        /* DomPDF élargit les tableaux à 100 % au-delà de la marge droite : largeur utile explicite (210 − 2 × 13 mm). */
        body .doc, body .acte { width: 184mm; max-width: none; padding: 0; font-size: 10px; line-height: 1.45; }
        body .doc-brand, body .acte-brand { font-size: 15px; }
        body .doc-title { font-size: 16px; }
        body .acte h1 { font-size: 16px; }
        body .acte h2 { font-size: 11px; }
        body .doc-stamp { top: 190px; right: 20px; font-size: 16px; }
        body .doc-totals tr.strong td { font-size: 11.5px; }
        body .acte { font-size: 10.5px; }
        body .acte p { margin-bottom: 6px; }
        body .acte-muted, body .acte-ref { font-size: 8.5px; }
        body .acte--attestation p { font-size: 11.5px; line-height: 1.8; margin-bottom: 12px; }
        body .acte--attestation .acte-head p { font-size: 8.5px; line-height: 1.45; margin-bottom: 0; }
        body .acte--attestation .acte-head p.acte-brand { font-size: 15px; }
        body .doc-lines th, body .doc-small th { font-size: 9px; }
        body .doc-label { font-size: 8.5px; }
        body .doc-party .name { font-size: 12px; }
        body .doc-notes { font-size: 8.5px; }
        body .doc-sign { font-size: 9px; }
    </style>
</head>
<body>
    @include($vue, $donnees)
</body>
</html>
