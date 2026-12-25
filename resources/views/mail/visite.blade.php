<x-mail::message>
# {{ __('prospects.mail.'.$type.'.title') }}

{{ __('prospects.mail.hello', ['nom' => $prospect->nom]) }}

{{ __('prospects.mail.'.$type.'.intro', ['centre' => $centre->nom, 'date' => $quand]) }}

@if ($type !== 'annulation')
- **{{ __('prospects.mail.when') }}** : {{ $quand }} ({{ trans_choice('prospects.mail.minutes', $visite->duree_minutes, ['count' => $visite->duree_minutes]) }})
@if ($centre->adresse)
- **{{ __('prospects.mail.where') }}** : {{ $centre->adresse }}
@endif
@if ($conseiller)
- **{{ __('prospects.mail.with') }}** : {{ $conseiller }}
@endif
@if ($centre->telephone)
- **{{ __('prospects.mail.phone') }}** : {{ $centre->telephone }}
@endif

{{ __('prospects.mail.ics') }}
@endif

{{ __('prospects.mail.'.$type.'.outro') }}

{{ __('prospects.mail.signature', ['centre' => $centre->nom]) }}
</x-mail::message>
