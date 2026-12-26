<x-mail::message>
# {{ __('demandes.mail.centre.'.$type, ['reference' => $demande->reference(), 'client' => $demande->client->raison_sociale, 'titre' => $demande->titre]) }}

- **{{ __('demandes.fields.client_id') }}** : {{ $demande->client->raison_sociale }}
- **{{ __('demandes.fields.categorie_id') }}** : {{ $demande->categorie->nom }} ({{ __('demandes.priorites.'.$demande->priorite) }})
@if ($demande->lieu)
- **{{ __('demandes.fields.lieu') }}** : {{ $demande->lieu }}
@endif
- **{{ __('demandes.fields.echeance') }}** : {{ $demande->echeance->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}

<x-mail::panel>
{{ $texte }}
</x-mail::panel>

<x-mail::button :url="$lien">
{{ __('demandes.mail.ouvrir') }}
</x-mail::button>
</x-mail::message>
