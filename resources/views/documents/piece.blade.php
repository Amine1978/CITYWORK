{{--
    Gabarit commun des pièces (facture, devis, avoir) : $doc vient de App\Support\Documents.
    CSS autonome et mise en page en tableaux, pour servir tel quel à l'aperçu, à
    l'impression et au PDF (DomPDF ne gère ni flexbox ni grid).
    Modèles : classique (bleu nuit), moderne (bandeau turquoise), sobre (noir, filets fins).
--}}
@php
    // Couleurs et logo de la charte du centre (data URI : utilisable par DomPDF).
    $dc ??= \App\Support\Charte\Charte::documents();
    $logoDoc ??= app(\App\Services\Marque::class)->dataUri();
@endphp
@once
<style>
    .doc-logo { display: block; max-height: 64px; max-width: 200px; margin: 0 0 10px; }
    .doc { position: relative; box-sizing: border-box; width: 100%; max-width: 820px; margin: 0 auto; padding: 44px 48px 40px; background: #fff; color: #16252b; font-family: Inter, 'Public Sans', 'DejaVu Sans', Arial, sans-serif; font-size: 12.5px; line-height: 1.5; }
    .doc * { box-sizing: border-box; }
    .doc table { width: 100%; border-collapse: collapse; }
    .doc td, .doc th { vertical-align: top; }
    .doc .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .doc .muted { color: #5b6b72; }
    .doc-brand { margin: 0 0 4px; font-size: 18px; font-weight: 700; letter-spacing: -.01em; }
    .doc-head td { padding: 0; }
    .doc-meta { width: auto; margin-left: auto; }
    .doc-meta td { padding: 2px 0 2px 16px; }
    .doc-meta td:first-child { color: #5b6b72; padding-left: 0; white-space: nowrap; }
    .doc-meta td.num { white-space: normal; max-width: 220px; }
    .doc-title { margin: 28px 0 18px; font-size: 20px; font-weight: 700; }
    .doc-label { margin: 0 0 4px; font-size: 10.5px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #5b6b72; }
    .doc-party { padding: 12px 14px; border: 1px solid #e3e8ea; border-radius: 8px; }
    .doc-party p { margin: 0; }
    .doc-party .name { font-size: 14px; font-weight: 700; margin-bottom: 2px; }
    .doc-lines { margin-top: 22px; }
    .doc-lines th { padding: 8px 10px; font-size: 11px; font-weight: 600; text-align: left; }
    .doc-lines td { padding: 10px; border-bottom: 1px solid #e3e8ea; }
    .doc-totals { width: 46%; margin: 14px 0 0 auto; }
    .doc-totals td { padding: 5px 10px; }
    .doc-totals tr.strong td { font-size: 14px; font-weight: 700; border-top: 2px solid #16252b; padding-top: 8px; }
    .doc-section { margin-top: 26px; }
    .doc-section h2 { margin: 0 0 6px; font-size: 13px; font-weight: 700; }
    .doc-small th { padding: 6px 10px; font-size: 11px; font-weight: 600; text-align: left; border-bottom: 1px solid #c9d2d6; }
    .doc-small td { padding: 6px 10px; border-bottom: 1px solid #eef1f2; }
    .doc-small tr.strong td { font-weight: 700; border-bottom: 0; }
    .doc-ttn { margin-top: 22px; border-collapse: collapse; font-size: 11px; color: #2c3a40; page-break-inside: avoid; }
    .doc-ttn td { vertical-align: middle; padding: 0; }
    .doc-ttn .doc-ttn-qr { padding-right: 12px; width: 92px; }
    .doc-ttn img { display: block; width: 88px; height: 88px; }
    .doc-ttn p { margin: 0 0 2px; }
    .doc-ttn .doc-ttn-label { font-weight: 700; text-transform: uppercase; letter-spacing: .04em; font-size: 9.5px; color: #5b6b72; }
    .doc-ttn .doc-ttn-sim { color: #b45309; }
    .doc-notes { margin-top: 28px; padding-top: 12px; border-top: 1px solid #e3e8ea; font-size: 11px; color: #5b6b72; }
    .doc-notes p { margin: 0 0 3px; }
    .doc-sign { margin-top: 30px; margin-left: auto; width: 46%; height: 90px; padding: 10px 12px; border: 1px dashed #9aa8ae; border-radius: 8px; font-size: 11px; color: #5b6b72; }
    .doc-stamp { position: absolute; top: 262px; right: 84px; padding: 6px 16px; border: 3px solid; border-radius: 8px; font-size: 20px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; transform: rotate(-12deg); opacity: .8; }
    .doc-stamp.danger { color: #c62828; border-color: #c62828; }
    .doc-stamp.success { color: #1b8a5a; border-color: #1b8a5a; }

    /* Classique : couleur secondaire (bleu nuit), titre souligné, en-tête de tableau plein. */
    .doc--classique .doc-brand { color: #{{ $dc['secondaire'] }}; }
    .doc--classique .doc-title { color: #{{ $dc['secondaire'] }}; padding-bottom: 6px; border-bottom: 3px solid #{{ $dc['secondaire'] }}; }
    .doc--classique .doc-lines th { background: #{{ $dc['secondaire'] }}; color: #fff; }
    .doc--classique .doc-totals tr.strong td { color: #{{ $dc['secondaire'] }}; border-top-color: #{{ $dc['secondaire'] }}; }

    /* Moderne : bandeau de la couleur primaire, en-tête de tableau pastel. */
    .doc--moderne .doc-brand { color: #{{ $dc['primaire'] }}; }
    .doc--moderne .doc-title { background: #{{ $dc['primaire'] }}; color: #fff; padding: 12px 16px; border-radius: 6px; }
    .doc--moderne .doc-lines th { background: #{{ $dc['pastel'] }}; color: #{{ $dc['fonce'] }}; }
    .doc--moderne .doc-party { background: #{{ $dc['fond'] }}; border-color: #{{ $dc['pastel'] }}; }
    .doc--moderne .doc-totals tr.strong td { color: #{{ $dc['fonce'] }}; border-top-color: #{{ $dc['primaire'] }}; }

    /* Sobre : noir, filets fins, titre espacé. */
    .doc--sobre { color: #111; }
    .doc--sobre .doc-brand { font-weight: 600; letter-spacing: .04em; }
    .doc--sobre .doc-title { font-weight: 500; letter-spacing: .18em; text-transform: uppercase; padding-bottom: 6px; border-bottom: 1px solid #111; }
    .doc--sobre .doc-lines th { background: none; border-bottom: 2px solid #111; }
    .doc--sobre .doc-party { border: 0; border-left: 1px solid #111; border-radius: 0; }
    .doc--sobre .doc-totals tr.strong td { border-top-width: 1px; }
</style>
@endonce

<article class="doc doc--{{ $doc['modele'] }}" data-modele="{{ $doc['modele'] }}" aria-label="{{ $doc['title'] }}">
    @if ($doc['stamp'])
        <div class="doc-stamp {{ $doc['stamp']['tone'] }}" aria-hidden="true">{{ $doc['stamp']['label'] }}</div>
    @endif

    <table class="doc-head" role="presentation">
        <tr>
            <td style="width: 55%">
                @if ($logoDoc)
                    <img src="{{ $logoDoc }}" alt="{{ $doc['emetteur']['nom'] }}" class="doc-logo">
                @endif
                <p class="doc-brand">{{ $doc['emetteur']['nom'] }}</p>
                @foreach ($doc['emetteur']['lignes'] as $l)
                    <div class="muted">{{ $l }}</div>
                @endforeach
            </td>
            <td>
                <table class="doc-meta" role="presentation">
                    @foreach ($doc['meta'] as [$label, $value])
                        <tr><td>{{ $label }}</td><td class="num"><strong>{{ $value }}</strong></td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <h1 class="doc-title">{{ $doc['title'] }}</h1>

    <table role="presentation">
        <tr>
            <td style="width: 50%; padding-right: 12px">
                <div class="doc-party">
                    <p class="doc-label">{{ $doc['destinataire']['label'] }}</p>
                    <p class="name">{{ $doc['destinataire']['nom'] }}</p>
                    @foreach ($doc['destinataire']['lignes'] as $l)
                        <p class="muted">{{ $l }}</p>
                    @endforeach
                </div>
            </td>
            <td></td>
        </tr>
    </table>

    <table class="doc-lines">
        <thead>
            <tr>
                <th>{{ __('factures.doc.designation') }}</th>
                <th class="num">{{ __('factures.doc.qty') }}</th>
                <th class="num">{{ __('factures.doc.unit_price') }}</th>
                <th class="num">{{ __('factures.doc.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($doc['lignes'] as $ligne)
                <tr>
                    <td>{{ $ligne['designation'] }}</td>
                    <td class="num">{{ $ligne['quantite'] }}</td>
                    <td class="num">{{ $ligne['pu'] }}</td>
                    <td class="num">{{ $ligne['montant'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="doc-totals">
        @foreach ($doc['totaux'] as [$label, $value, $strong])
            <tr @class(['strong' => $strong])><td>{{ $label }}</td><td class="num">{{ $value }}</td></tr>
        @endforeach
    </table>

    @if ($doc['reglements'])
        <div class="doc-section">
            <h2>{{ __('factures.doc.payments') }}</h2>
            <table class="doc-small">
                <thead>
                    <tr>
                        <th>{{ __('factures.columns.date') }}</th>
                        <th>{{ __('factures.payment.mode') }}</th>
                        <th>{{ __('factures.payment.reference') }}</th>
                        <th class="num">{{ __('factures.payment.montant') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($doc['reglements'] as [$date, $mode, $ref, $montant])
                        <tr><td>{{ $date }}</td><td>{{ $mode }}</td><td>{{ $ref }}</td><td class="num">{{ $montant }}</td></tr>
                    @endforeach
                    <tr class="strong"><td colspan="3">{{ __('factures.doc.rest') }}</td><td class="num">{{ $doc['reste'] }}</td></tr>
                </tbody>
            </table>
        </div>
    @endif

    @if ($doc['signature'])
        <div class="doc-sign">{{ $doc['signature'] }}</div>
    @endif

    @if (! empty($doc['ttn']))
        <table class="doc-ttn" role="presentation"><tr>
            @if ($doc['ttn']['qr'])
                <td class="doc-ttn-qr"><img src="{{ $doc['ttn']['qr'] }}" alt="{{ __('elfatoora.pdf.qr_alt') }}" width="88" height="88"></td>
            @endif
            <td>
                <p class="doc-ttn-label">{{ __('elfatoora.title') }}</p>
                <p>{{ $doc['ttn']['mention'] }}</p>
                @if ($doc['ttn']['simulation'])<p class="doc-ttn-sim">{{ __('elfatoora.pdf.simulation') }}</p>@endif
            </td>
        </tr></table>
    @endif

    <div class="doc-notes">
        @foreach ($doc['notes'] as $note)
            <p>{{ $note }}</p>
        @endforeach
    </div>
</article>
