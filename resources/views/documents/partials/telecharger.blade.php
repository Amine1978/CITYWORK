{{-- Menu « Télécharger » : $liens = ['pdf' => url, 'docx' => url]. Le PDF s'ouvre dans un nouvel onglet. --}}
<x-ui.dropdown width="w-52">
    <x-slot:trigger>
        <x-ui.button size="sm" icon="arrow-down-tray" icon-right="chevron-down" aria-haspopup="menu">{{ __('documents.download') }}</x-ui.button>
    </x-slot:trigger>
    <x-ui.dropdown-item :href="$liens['pdf']" icon="document-text" target="_blank" rel="noopener">{{ __('documents.pdf') }}</x-ui.dropdown-item>
    <x-ui.dropdown-item :href="$liens['docx']" icon="document-arrow-down">{{ __('documents.word') }}</x-ui.dropdown-item>
</x-ui.dropdown>
