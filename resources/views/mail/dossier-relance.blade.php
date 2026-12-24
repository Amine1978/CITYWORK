<x-mail::message>
# {{ __('dossiers.mail.title') }}

{{ __('dossiers.mail.intro', ['client' => $client->raison_sociale, 'centre' => $centre->nom]) }}

@foreach ($pieces as $p)
- **{{ $p['nom'] }}** — {{ __('dossiers.mail.statuts.'.$p['statut'], ['date' => $p['expire_le'] ? \App\Support\Fmt::date($p['expire_le']) : '']) }}@if ($p['motif']) ({{ $p['motif'] }})@endif

@endforeach

<x-mail::button :url="$lien">
{{ __('dossiers.mail.button') }}
</x-mail::button>

{{ __('dossiers.mail.outro') }}
</x-mail::message>
