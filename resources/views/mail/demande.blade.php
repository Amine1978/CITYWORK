<x-mail::message>
# {{ __('demandes.mail.'.$type.'.title') }}

{{ __('demandes.mail.hello', ['client' => $demande->client->raison_sociale]) }}

{{ __('demandes.mail.'.$type.'.intro', ['reference' => $demande->reference(), 'titre' => $demande->titre, 'date' => $demande->echeance->setTimezone('Africa/Tunis')->format('d/m/Y à H:i')]) }}

@if ($texte)
<x-mail::panel>
{{ $texte }}
</x-mail::panel>
@endif

<x-mail::button :url="$lien">
{{ __('demandes.mail.button') }}
</x-mail::button>

{{ __('demandes.mail.'.$type.'.outro') }}

{{ __('demandes.mail.signature', ['centre' => $centre->nom]) }}
</x-mail::message>
