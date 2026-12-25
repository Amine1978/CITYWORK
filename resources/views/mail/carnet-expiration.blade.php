<x-mail::message>
# {{ __('flex.mail.title') }}

{{ __('flex.mail.intro', ['client' => $client->raison_sociale, 'carnet' => $carnet->nom, 'date' => \App\Support\Fmt::date($carnet->expire_le)]) }}

- {{ trans_choice('flex.mail.days_left', $carnet->journeesRestantes(), ['count' => $carnet->journeesRestantes()]) }}
@if ($carnet->demi_journees_salle > 0)
- {{ trans_choice('flex.mail.salle_left', $carnet->salleRestantes(), ['count' => $carnet->salleRestantes()]) }}
@endif

<x-mail::button :url="$lien">
{{ __('flex.mail.button') }}
</x-mail::button>

{{ __('flex.mail.outro', ['centre' => $centre->nom]) }}
</x-mail::message>
