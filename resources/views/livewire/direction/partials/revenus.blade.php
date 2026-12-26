<p class="text-sm text-ink-muted dark:text-slate-400">{{ $p->vueLabel() }} · <span class="font-semibold text-ink dark:text-white">{{ $d['total']->format() }}</span> {{ __('direction.ht') }}</p>
@if ($d['activites'] === [])
    <x-ui.card><x-ui.empty-state :title="__('direction.ca.empty')" illustration="invoice" class="py-8" /></x-ui.card>
@else
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.card :title="__('direction.ca.activites')" :description="__('direction.ca.activites_hint')"><x-direction.parts :lignes="$d['activites']" /></x-ui.card>
        <x-ui.card :title="__('direction.ca.formules')" :description="__('direction.ca.formules_hint')"><x-direction.parts :lignes="$d['formules']" /></x-ui.card>
    </div>
    <x-ui.card :title="__('direction.ca.clients')" :description="__('direction.ca.clients_hint', ['n' => count($d['premiers']['clients']), 'total' => $d['premiers']['nombre'], 'part' => str_replace('.', ',', (string) $d['premiers']['part'])])">
        <x-direction.parts :lignes="$d['premiers']['clients']" nom="nom" :lien="auth()->user()->can(\App\Enums\Permission::ClientsVoir->value)" />
    </x-ui.card>
@endif
