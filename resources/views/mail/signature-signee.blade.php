<x-mail::message>
# {{ __('signatures.mail.signed_title') }}

{{ __('signatures.mail.signed_intro', ['titre' => $acte['title'], 'signataire' => $signataire, 'le' => $le]) }}

{{ __('signatures.mail.signed_attachment') }}

{{ __('signatures.mail.signed_outro', ['centre' => $centre->nom]) }}
</x-mail::message>
