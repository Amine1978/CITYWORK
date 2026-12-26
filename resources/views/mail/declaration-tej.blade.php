<x-mail::message>
# {{ __('tej.title') }}

{{ $raison !== null ? __('tej.mail.incomplet', ['mois' => $libelle, 'raison' => $raison]) : __('tej.mail.pret', ['mois' => $libelle]) }}

- **{{ __('tej.mail.nombre') }}** : {{ $nombre }}
- **{{ __('tej.mail.montant') }}** : {{ $total->format() }}
- **{{ __('tej.mail.echeance') }}** : {{ $echeance->format('d/m/Y') }}

<x-mail::button :url="$lien">
{{ __('tej.mail.button') }}
</x-mail::button>

{{ $centre->nom }}
</x-mail::message>
