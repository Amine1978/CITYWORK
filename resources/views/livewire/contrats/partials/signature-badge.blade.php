{{-- État de la signature électronique d'un contrat (relation derniereSignature chargée) ; rien si jamais envoyé. --}}
@php
    $sig = $contrat->derniereSignature;
    $etat = $sig?->etat() ?? 'none';
    $couleur = ['signee' => 'success', 'a_signer' => 'warning', 'expiree' => 'danger', 'annulee' => 'neutral', 'none' => 'neutral'][$etat];
    $detail = match ($etat) {
        'signee' => __('signatures.signed_on', ['date' => \App\Support\Fmt::date($sig->signee_le), 'nom' => $sig->signataire_nom]),
        'a_signer', 'expiree' => __('signatures.sent_on', ['date' => \App\Support\Fmt::date($sig->envoyee_le ?? $sig->created_at), 'email' => $sig->email]),
        default => null,
    };
@endphp
@if ($sig)
<x-ui.badge :color="$couleur" :dot="$etat !== 'signee'" :icon="$etat === 'signee' ? 'check-badge' : null" :title="$detail">{{ __('signatures.status.'.$etat) }}</x-ui.badge>
@endif
