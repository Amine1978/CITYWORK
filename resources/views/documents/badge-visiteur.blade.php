<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ __('visiteurs.badge.titre') }} {{ $v->badgeLibelle() }}</title>
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #16252B; }
    .bandeau { background: #{{ $couleurs['primaire'] }}; color: #fff; height: 30pt; }
    .bandeau td { padding: 0 9pt; vertical-align: middle; }
    .titre { font-size: 12pt; font-weight: bold; letter-spacing: 3pt; }
    .numero { font-size: 11pt; font-weight: bold; text-align: right; }
    .corps { padding: 7pt 9pt 0 9pt; }
    .nom { font-size: 13pt; font-weight: bold; line-height: 1.15; }
    .societe { font-size: 8pt; color: #5B6B72; margin-top: 1pt; }
    .visite { font-size: 7pt; color: #5B6B72; margin-top: 6pt; text-transform: uppercase; letter-spacing: .5pt; }
    .client { font-size: 9.5pt; font-weight: bold; color: #{{ $couleurs['secondaire'] }}; }
    .pied { position: absolute; bottom: 6pt; left: 9pt; width: 225pt; font-size: 6.5pt; color: #5B6B72; }
    .pied td { vertical-align: bottom; }
    .logo { max-height: 18pt; max-width: 60pt; }
</style>
</head>
<body>
    <table class="bandeau" width="100%" cellspacing="0" cellpadding="0">
        <tr><td class="titre">{{ __('visiteurs.badge.titre') }}</td><td class="numero">{{ $v->badgeLibelle() }}</td></tr>
    </table>
    <div class="corps">
        <div class="nom">{{ \Illuminate\Support\Str::limit($v->nom, 34) }}</div>
        @if ($v->societe)<div class="societe">{{ \Illuminate\Support\Str::limit($v->societe, 48) }}</div>@endif
        <div class="visite">{{ __('visiteurs.badge.visite') }}</div>
        <div class="client">{{ \Illuminate\Support\Str::limit($v->client?->raison_sociale ?? $centre->nom, 40) }}</div>
    </div>
    <table class="pied" cellspacing="0" cellpadding="0">
        <tr>
            <td>{{ __('visiteurs.badge.valable', ['date' => ($v->arrive_le ?? now())->format('d/m/Y')]) }}<br>{{ __('visiteurs.badge.rendre') }}</td>
            <td style="text-align:right; width: 64pt">@if ($logo)<img class="logo" src="{{ $logo }}" alt="">@else<strong>{{ $centre->nom }}</strong>@endif</td>
        </tr>
    </table>
</body>
</html>
