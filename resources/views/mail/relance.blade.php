<x-mail::message>
@foreach ($paragraphes as $p)
{!! nl2br(e($p)) !!}

@endforeach
@if ($lienPaiement)
{{ __('paiements.mail_line') }}

<x-mail::button :url="$lienPaiement">
{{ __('paiements.mail_button') }}
</x-mail::button>

@endif
<x-mail::subcopy>
{{ $centre->nom }}@if ($centre->adresse) · {{ $centre->adresse }}@endif @if ($centre->telephone) · {{ $centre->telephone }}@endif
</x-mail::subcopy>
</x-mail::message>
