<x-mail::message>
# {{ __('signatures.mail.invite_title') }}

{{ __('signatures.mail.invite_intro', ['client' => $acte['client']['raison_sociale'], 'centre' => $centre->nom]) }}

**{{ $acte['title'] }}** — {{ __('signatures.mail.period', ['du' => $acte['du'], 'au' => $acte['au']]) }}

<x-mail::button :url="$lien">
{{ __('signatures.mail.invite_button') }}
</x-mail::button>

{{ __('signatures.mail.invite_steps') }}

{{ __('signatures.mail.invite_expiry', ['date' => $expire]) }}

<x-mail::subcopy>
{{ __('signatures.mail.invite_ignore') }}
</x-mail::subcopy>
</x-mail::message>
