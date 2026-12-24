<div>
    <x-ui.page-header :title="__('dossiers.portal.title')" :description="__('dossiers.portal.intro', ['centre' => $centre->nom])" icon="folder-open" />
    <div class="max-w-3xl">
        <livewire:dossiers.dossier-client :client="$client" />
    </div>
</div>
