<x-mail::message>
# {{ __('direction.rapport.titre', ['mois' => mb_strtolower($p->moisLabel())]) }}

{{ __('direction.mail.intro', ['mois' => mb_strtolower($p->moisLabel())]) }}

- **{{ __('direction.kpi.mois', ['mois' => mb_strtolower($p->moisLabel())]) }}** : {{ $s['mois']['montant']->format() }}
- **{{ __('direction.kpi.annee', ['annee' => $p->mois->year]) }}** : {{ $s['annee']['montant']->format() }}
- **{{ __('direction.kpi.recurrent') }}** : {{ $s['recurrent']['revenu']->format() }}
- **{{ __('direction.kpi.impayes', ['date' => $p->au->format('d/m/Y')]) }}** : {{ $s['impayes']['total']->format() }}

<x-mail::button :url="$lien">
{{ __('direction.mail.button') }}
</x-mail::button>

{{ $centre->nom }}
</x-mail::message>
