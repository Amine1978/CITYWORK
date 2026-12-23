{{--
    Statut de facturation d'une réservation (salle ou bureau) : $pieces (pièces liées), $aFacturer (reste à émettre).
    Un mémoire de règlement laisse la réservation « À facturer » (la facture viendra au règlement), avec le badge du mémoire ;
    une facture éditée s'affiche seule.
--}}
@php
    $toutes = collect($pieces)->filter()->unique('id');
    $annulees = $toutes->filter(fn ($f) => $f->statut === \App\Enums\StatutFacture::Annulee);
    $actives = $toutes->diffKeys($annulees);
    $memoires = $actives->filter(fn ($f) => $f->estMemoire());
    $factures = $actives->reject(fn ($f) => $f->estMemoire());
@endphp
@if ($aFacturer || $memoires->isNotEmpty())
    <x-ui.badge color="warning" dot>{{ __('factures.statut_resa.to_invoice') }}</x-ui.badge>
@endif
@foreach ($memoires as $f)
    <a href="{{ route('factures.show', $f->id) }}" wire:navigate class="hover:underline" title="{{ __('factures.statut_resa.memoire_title', ['numero' => $f->numero]) }}"><x-ui.badge color="info" icon="document-text">{{ $f->numero }}</x-ui.badge></a>
@endforeach
@foreach ($factures as $f)
    <a href="{{ route('factures.show', $f->id) }}" wire:navigate class="hover:underline" title="{{ __('factures.statut_resa.facture_title', ['numero' => $f->numero]) }}"><x-ui.badge color="primary" icon="document-check">{{ $f->numero }}</x-ui.badge></a>
@endforeach
@foreach ($annulees as $f)
    <a href="{{ route('factures.show', $f->id) }}" wire:navigate class="hover:underline" title="{{ __('factures.statut_resa.cancelled_title', ['titre' => $f->titre()]) }}"><x-ui.badge color="neutral"><span class="line-through">{{ $f->numero }}</span></x-ui.badge></a>
@endforeach
