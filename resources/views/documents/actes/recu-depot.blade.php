{{--
    Reçu de restitution du dépôt de garantie : encaissements, imputations, remboursements.
    $acte : en-tête (centre, référence) ; $depot : dépôt soldé avec ses mouvements.
--}}
@include('documents.actes.styles')
<article class="acte acte--recu" aria-label="{{ $acte['title'] }}">
    @include('documents.actes.en-tete')

    <h1>{{ $acte['title'] }}</h1>

    <p>{{ __('depots.receipt_intro', ['centre' => $acte['centre']['nom'], 'client' => $acte['client']]) }}</p>

    <table class="acte-table" style="width:100%; border-collapse:collapse; margin:10px 0;">
        <thead>
            <tr>
                <th style="text-align:left; border-bottom:1px solid #999; padding:4px;">{{ __('factures.payment.date') }}</th>
                <th style="text-align:left; border-bottom:1px solid #999; padding:4px;">{{ __('factures.doc.designation') }}</th>
                <th style="text-align:right; border-bottom:1px solid #999; padding:4px;">{{ __('factures.payment.montant') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($depot->mouvements as $m)
                <tr>
                    <td style="padding:4px; border-bottom:1px solid #eee;">{{ \App\Support\Fmt::date($m->date) }}</td>
                    <td style="padding:4px; border-bottom:1px solid #eee;">{{ __('depots.types.'.$m->type, ['facture' => $m->facture?->numero ?? '—']) }}@if ($m->mode && ! $m->mode->estCaution()) ({{ mb_strtolower($m->mode->label()) }}@if ($m->numero) n° {{ $m->numero }}@endif)@endif</td>
                    <td style="padding:4px; border-bottom:1px solid #eee; text-align:right;">{{ $m->type === 'encaissement' ? '' : '− ' }}{{ $m->montant->format() }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="padding:6px 4px; font-weight:bold;">{{ __('depots.receipt_total') }}</td>
                <td style="padding:6px 4px; font-weight:bold; text-align:right;">{{ $acte['rendu'] }}</td>
            </tr>
        </tfoot>
    </table>

    <p class="acte-fait">Fait à {{ $acte['ville'] }}, le {{ $acte['fait_le'] }}.</p>

    <table class="acte-cachet" style="width:100%;">
        <tr>
            <td style="width:50%;"><p><strong>{{ $acte['centre']['nom'] }}</strong></p><p class="acte-muted">Cachet et signature</p></td>
            <td style="width:50%;"><p><strong>{{ $acte['client'] }}</strong></p><p class="acte-muted">Signature (reçu)</p></td>
        </tr>
    </table>
</article>
