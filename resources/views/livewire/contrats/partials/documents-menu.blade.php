{{-- Menu des documents d'un contrat : contrat à signer et attestation de domiciliation. --}}
@php
    $peutContrat = auth()->user()->can('document', $contrat);
    $peutAttestation = auth()->user()->can('attestation', $contrat);
@endphp
@if ($peutContrat || $peutAttestation)
    <x-ui.dropdown width="w-64" :align="($compact ?? false) ? 'right' : 'left'">
        <x-slot:trigger>
            @if ($compact ?? false)
                <x-ui.button variant="ghost" size="icon" icon="document-text" :title="__('actes.documents')" aria-haspopup="menu"><span class="sr-only">{{ __('actes.documents') }}</span></x-ui.button>
            @else
                <x-ui.button variant="ghost" size="sm" icon="document-text" icon-right="chevron-down" aria-haspopup="menu">{{ __('actes.documents') }}</x-ui.button>
            @endif
        </x-slot:trigger>
        @if ($peutContrat)
            <x-ui.dropdown-item :href="route('contrats.document', ['contrat' => $contrat->id, 'type' => 'contrat'])" icon="document-text" wire:navigate>{{ __('actes.contrat.label') }}</x-ui.dropdown-item>
        @endif
        @if ($peutAttestation)
            <x-ui.dropdown-item :href="route('contrats.document', ['contrat' => $contrat->id, 'type' => 'attestation'])" icon="check-badge" wire:navigate>{{ __('actes.attestation.label') }}</x-ui.dropdown-item>
        @endif
    </x-ui.dropdown>
@endif
