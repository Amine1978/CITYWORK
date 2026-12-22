@props(['url'])
@php
    // Logo du centre en tête des e-mails ; les clients de messagerie lisent mal le SVG :
    // seul un logo matriciel est utilisé, sinon le nom du centre.
    $marque = app(\App\Services\Marque::class);
    $logoMail = $marque->cheminMatriciel() !== null || in_array($marque->chemin() ? $marque->mime((string) $marque->chemin()) : '', ['image/webp'], true) ? $marque->url() : null;
    $nomCentre = \App\Models\Centre::current()->nom;
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logoMail)
<img src="{{ $logoMail }}" alt="{{ $nomCentre }}" height="56" style="height: 56px; max-height: 56px; width: auto; border: 0;">
@else
{{ $nomCentre }}
@endif
</a>
</td>
</tr>
