<x-mail::message>
{{ $contact ? __('avis.mail.hello_name', ['nom' => $contact]) : __('avis.mail.hello') }}

{{ __('avis.mail.intro', ['mois' => $avis->moisLabel(), 'numero' => $avis->numero]) }}

<x-mail::panel>
**{{ __('avis.mail.amount', ['montant' => $montant]) }}**<br>
{{ __('avis.mail.due', ['date' => $echeance]) }}
</x-mail::panel>

@if ($rib)
{{ __('avis.mail.rib', ['rib' => $rib, 'numero' => $avis->numero]) }}
@else
{{ __('avis.mail.reference', ['numero' => $avis->numero]) }}
@endif

@if ($lienPaiement)
{{ __('paiements.mail_line') }}

<x-mail::button :url="$lienPaiement">
{{ __('paiements.mail_button') }}
</x-mail::button>

@endif
{{ __('avis.mail.not_invoice') }}

{{ __('avis.mail.thanks') }}<br>
{{ $centre->nom }}

<x-mail::subcopy>
{{ $centre->nom }}@if ($centre->adresse) · {{ $centre->adresse }}@endif @if ($centre->telephone) · {{ $centre->telephone }}@endif
</x-mail::subcopy>
</x-mail::message>
