{{-- Menu des documents d'un contrat : contrat à signer, signature électronique, attestation de domiciliation et contrat de résiliation (contrat résilié). --}}
@php
    $peutContrat = auth()->user()->can('document', $contrat);
    $reponseAttestation = \Illuminate\Support\Facades\Gate::inspect('attestation', $contrat);
    $peutAttestation = $reponseAttestation->allowed();
    // Refus « dossier incomplet » (message) : l'entrée reste visible, désactivée.
    $attestationBloquee = ! $peutAttestation && $reponseAttestation->message() !== null;
    $peutSigner = auth()->user()->can('signer', $contrat);
    $sig = $contrat->derniereSignature;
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
        @if ($attestationBloquee)
            <div class="flex items-start gap-2 px-3 py-2 text-sm text-ink-muted dark:text-slate-400" title="{{ $reponseAttestation->message() }}">
                <x-heroicon-o-folder-open class="mt-0.5 size-4.5 shrink-0" aria-hidden="true" /><span>{{ __('dossiers.attestation_menu') }}</span>
            </div>
        @endif
        @if ($peutAttestation)
            <x-ui.dropdown-item :href="route('contrats.document', ['contrat' => $contrat->id, 'type' => 'attestation'])" icon="check-badge" wire:navigate>{{ __('actes.attestation.label') }}</x-ui.dropdown-item>
        @endif
        @can('resiliation', $contrat)
            <x-ui.dropdown-item :href="route('contrats.document', ['contrat' => $contrat->id, 'type' => 'resiliation'])" icon="document-minus" wire:navigate>{{ __('actes.resiliation.label') }}</x-ui.dropdown-item>
        @endcan
        @if ($peutContrat && $sig?->estSignee())
            <x-ui.dropdown-item :href="route('contrats.signature.pdf', $contrat->id)" icon="document-check" target="_blank">{{ __('signatures.download_signed') }}</x-ui.dropdown-item>
        @endif
        @if ($peutSigner && ! $sig?->estSignee())
            <div class="my-1 border-t border-slate-100 dark:border-white/8" role="separator"></div>
            @if ($sig && $sig->statut === \App\Models\SignatureContrat::ENVOYEE)
                <x-ui.dropdown-item icon="paper-airplane" wire:click="relancerSignature({{ $sig->id }})">{{ __('signatures.remind') }}</x-ui.dropdown-item>
                <x-ui.dropdown-item icon="x-circle" tone="danger" wire:click="annulerSignature({{ $sig->id }})" wire:confirm="{{ __('signatures.cancel') }} ?">{{ __('signatures.cancel') }}</x-ui.dropdown-item>
            @else
                <x-ui.dropdown-item icon="pencil-square" wire:click="preparerSignature({{ $contrat->id }})">{{ __('signatures.send') }}</x-ui.dropdown-item>
            @endif
        @endif
    </x-ui.dropdown>
@endif
