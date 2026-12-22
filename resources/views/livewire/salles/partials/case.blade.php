{{-- Case occupée du planning des salles. --}}
<div @class(['flex min-h-0 flex-col justify-center rounded-lg bg-amber-100 px-2 py-1 text-xs text-amber-900 ring-1 ring-inset ring-amber-300/60 dark:bg-amber-400/15 dark:text-amber-100 dark:ring-amber-400/25', 'flex-1' => true])
    title="{{ $r->client->raison_sociale }} — {{ $r->creneau->label() }} ({{ $r->creneau->horaires() }})">
    <p class="truncate font-semibold">{{ $r->client->raison_sociale }}</p>
    <p class="truncate opacity-75">{{ $plein ? __('salles.creneaux.journee') : $r->creneau->label() }}@if ($r->montant_ht->isZero()) · {{ __('salles.included') }}@endif</p>
</div>
