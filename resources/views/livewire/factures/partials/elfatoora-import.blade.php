{{-- Import du XML signé hors application (clé USB / outil de signature TTN). --}}
<x-ui.modal wire:model="showImportModal" :title="__('elfatoora.import.title')" :description="__('elfatoora.import.text')" icon="arrow-up-tray" width="max-w-lg">
    <x-ui.field :label="__('elfatoora.import.file')" for="xml-signe" error="xmlSigne" required>
        <input id="xml-signe" type="file" wire:model="xmlSigne" accept=".xml,application/xml,text/xml"
            class="mt-1.5 block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-1.5 file:font-medium file:text-primary-700 dark:file:bg-primary-400/10 dark:file:text-primary-200">
    </x-ui.field>
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        <x-ui.button icon="paper-airplane" wire:click="importerSigne" loading="importerSigne,xmlSigne">{{ __('elfatoora.import.submit') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
