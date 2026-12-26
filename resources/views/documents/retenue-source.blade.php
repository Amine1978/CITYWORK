{{-- Attestation de retenue à la source opérée sur un fournisseur (PDF DomPDF). --}}
@php $d = $p->depense; $f = $d->fournisseur; $t = fn ($c, $r = []) => __('depenses.retenues.doc.'.$c, $r); $sec = '#'.$couleurs['secondaire']; @endphp
<style>
    .rs { width: 174mm; font-size: 11px; line-height: 1.5; color: #16252B; }
    .rs table { width: 100%; border-collapse: collapse; }
    .rs h1 { font-size: 18px; margin: 26px 0 14px; color: {{ $sec }}; border-bottom: 2px solid #{{ $couleurs['primaire'] }}; padding-bottom: 6px; }
    .rs .muted { color: #5B6B72; font-size: 9.5px; }
    .rs .parties td { width: 50%; vertical-align: top; padding: 10px 12px; background: #{{ $couleurs['fond'] }}; border: 3px solid #fff; }
    .rs .l td { padding: 7px 4px; border-bottom: 1px solid #E3E8EA; }
    .rs .l td + td { text-align: right; }
    .rs .fort td { font-weight: bold; font-size: 13px; border-bottom: 0; }
</style>
<div class="rs">
    <table><tr>
        <td>@if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 48px; max-width: 150px"><br>@endif<strong style="font-size: 14px">{{ $centre->nom }}</strong></td>
        <td style="text-align: right" class="muted">{{ $p->piece() }}@if ($p->certificat_tej)<br>{{ $t('tej', ['numero' => $p->certificat_tej]) }}@endif</td>
    </tr></table>
    <h1>{{ __('depenses.retenues.pdf_title') }}</h1>
    <table class="parties"><tr>
        <td><span class="muted">{{ $t('payer') }}</span><br><strong>{{ $centre->nom }}</strong><br>{{ $centre->adresse }}@if ($centre->matricule_fiscal)<br>MF : {{ $centre->matricule_fiscal }}@endif</td>
        <td><span class="muted">{{ $t('beneficiary') }}</span><br><strong>{{ $d->tiers() }}</strong><br>{{ $f?->adresse }}@if ($f?->matricule_fiscal)<br>MF ou CIN : {{ $f->matricule_fiscal }}@endif</td>
    </tr></table>
    <p style="margin: 18px 0 8px">{{ $t('intro') }}</p>
    <table class="l">
        <tr><td>{{ $t('date') }}</td><td>{{ \App\Support\Fmt::date($p->date) }}</td></tr>
        <tr><td>{{ $t('invoice') }}</td><td>{{ $d->numero_piece ?? $d->piece() }} – {{ \App\Support\Fmt::date($d->date) }}</td></tr>
        <tr><td>{{ $t('object') }}</td><td>{{ $d->libelle }}</td></tr>
        <tr><td>{{ $t('ttc') }}</td><td>{{ $d->total_ht->plus($d->tva)->format() }}</td></tr>
        <tr><td>{{ $t('vat') }}</td><td>{{ $d->tva->format() }}</td></tr>
        <tr><td>{{ $t('rate') }}</td><td>{{ $p->tauxLabel() }}</td></tr>
        <tr><td>{{ $t('net') }}</td><td>{{ $d->net->minus($p->montant)->format() }}</td></tr>
        <tr class="fort"><td>{{ $t('withheld') }}</td><td>{{ $p->montant->format() }}</td></tr>
    </table>
    <p style="margin-top: 26px">{{ $t('done', ['ville' => config('citywork.ville'), 'date' => \App\Support\Fmt::date(today())]) }}</p>
    <p class="muted" style="margin: 4px 0 70px">{{ $t('sign') }}</p>
    <p class="muted" style="border-top: 1px solid #E3E8EA; padding-top: 8px">{{ $t('notice') }}</p>
</div>
