<x-mail::message>
# {{ __('prospects.mail.nouveau.title') }}

- **{{ __('prospects.fields.nom') }}** : {{ $prospect->nom }}
@if ($prospect->societe)
- **{{ __('prospects.fields.societe') }}** : {{ $prospect->societe }}
@endif
@if ($prospect->email)
- **{{ __('prospects.fields.email') }}** : {{ $prospect->email }}
@endif
@if ($prospect->telephone)
- **{{ __('prospects.fields.telephone') }}** : {{ $prospect->telephone }}
@endif
@if ($prospect->formule)
- **{{ __('prospects.fields.formule_id') }}** : {{ $prospect->formule->nom }}
@endif

<x-mail::panel>
{{ $texte }}
</x-mail::panel>

<x-mail::button :url="$lien">
{{ __('prospects.mail.nouveau.button') }}
</x-mail::button>
</x-mail::message>
