<x-mail::message>
# {{ __('signatures.mail.code_title') }}

{{ __('signatures.mail.code_intro', ['titre' => $titre]) }}

<x-mail::panel>
<span style="font-size: 26px; font-weight: 700; letter-spacing: 6px;">{{ $code }}</span>
</x-mail::panel>

{{ __('signatures.mail.code_expiry', ['minutes' => $minutes]) }}

<x-mail::subcopy>
{{ __('signatures.mail.code_ignore', ['centre' => $centre->nom]) }}
</x-mail::subcopy>
</x-mail::message>
