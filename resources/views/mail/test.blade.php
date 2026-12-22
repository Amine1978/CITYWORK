<x-mail::message>
# {{ __('messagerie.mail.title') }}

{{ __('messagerie.mail.intro', ['centre' => $centre->nom]) }}

<x-mail::table>
| | |
|:--|:--|
| {{ __('messagerie.fields.hote') }} | {{ $configuration['hote'] ?? '—' }} |
| {{ __('messagerie.fields.port') }} | {{ $configuration['port'] ?? '—' }} ({{ $configuration['chiffrement'] }}) |
| {{ __('messagerie.fields.expediteur') }} | {{ $configuration['expediteur'] }} |
| {{ __('messagerie.mail.sent_on') }} | {{ $date }} |
@if ($demandeur)
| {{ __('messagerie.mail.by') }} | {{ $demandeur }} |
@endif
</x-mail::table>

{{ __('messagerie.mail.outro') }}
</x-mail::message>
