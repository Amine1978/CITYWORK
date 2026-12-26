{{-- État d'une dépense : statut, reste d'un paiement partiel, jours de retard. --}}
@props(['d'])
@php $retard = $d->joursRetard(); @endphp
<span class="inline-flex flex-col items-start gap-1">
    <x-ui.badge :color="$retard > 0 ? 'danger' : $d->statut->color()" dot>{{ $retard > 0 ? __('depenses.late', ['jours' => $retard]) : $d->statut->label() }}</x-ui.badge>
    @if ($d->statut === \App\Enums\StatutDepense::Partiel)<span class="text-xs text-ink-muted tabular dark:text-slate-400">{{ __('depenses.rest', ['montant' => $d->reste()->format()]) }}</span>@endif
</span>
