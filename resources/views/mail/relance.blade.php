<x-mail::message>
@foreach ($paragraphes as $p)
{!! nl2br(e($p)) !!}

@endforeach
<x-mail::subcopy>
{{ $centre->nom }}@if ($centre->adresse) · {{ $centre->adresse }}@endif @if ($centre->telephone) · {{ $centre->telephone }}@endif
</x-mail::subcopy>
</x-mail::message>
