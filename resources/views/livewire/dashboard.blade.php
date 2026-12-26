<div>
    {{-- Bandeau d'accueil --}}
    <section class="relative mb-8 overflow-hidden rounded-[20px] bg-primary-700 px-6 py-8 text-white shadow-[var(--shadow-lift)] sm:px-10 dark:bg-primary-900">
        <div class="pointer-events-none absolute -top-20 -right-10 size-72 rounded-full bg-primary-400/40 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 left-1/3 size-72 rounded-full bg-accent-400/25 blur-3xl"></div>
        <div class="relative flex flex-wrap items-center justify-between gap-6">
            <div>
                <p class="text-sm font-medium text-primary-100">{{ ucfirst(now()->translatedFormat('l j F Y')) }}</p>
                <h1 class="mt-1 text-3xl font-bold sm:text-4xl">{{ $greeting }}, {{ \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name }} 👋</h1>
                <p class="mt-2 max-w-xl text-primary-50/90">{{ __('dashboard.intro', ['centre' => $centre->nom]) }}</p>
            </div>
            <x-ui.illustration name="desk" class="hidden h-32 w-auto md:block [&_.fill-white]:fill-white/95" />
        </div>
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Indicateurs --}}
        <div class="grid grid-cols-1 content-start gap-4 sm:grid-cols-2 lg:col-span-2">
            <x-ui.stat :label="__('dashboard.kpi.clients')" :value="$kpi['clients']" icon="users" tone="primary"
                :hint="__('dashboard.kpi.clients_hint')" :href="auth()->user()->can('viewAny', \App\Models\Client::class) ? route('clients.index', ['etat' => 'en_cours']) : null" />
            <x-ui.stat :label="__('dashboard.kpi.occupancy')" :value="$kpi['occupation'] === null ? '—' : $kpi['occupation'].' %'" icon="building-office-2" tone="success" :trend="$graphes['occupation'] ? array_slice($graphes['occupation']['taux'], -6) : []"
                :hint="trans_choice('dashboard.kpi.occupancy_hint', $kpi['bureaux'], ['occupes' => $kpi['occupes'], 'count' => $kpi['bureaux']])" :href="auth()->user()->can('viewAny', \App\Models\Bureau::class) ? route('bureaux.index') : null" />
            <x-ui.stat :label="__('dashboard.kpi.mail')" :value="$kpi['courrier']" icon="envelope" tone="amber"
                :hint="__('dashboard.kpi.mail_hint')" :href="auth()->user()->can('viewAny', \App\Models\Courrier::class) ? route('courrier.index') : null" />
            <x-ui.stat :label="__('dashboard.kpi.renew')" :value="$kpi['renouveler']" icon="arrow-path" :tone="$kpi['renouveler'] > 0 ? 'danger' : 'night'"
                :hint="__('dashboard.kpi.renew_hint')" :href="auth()->user()->can('viewAny', \App\Models\Contrat::class) ? route('contrats.index', ['vue' => 'a_renouveler']) : null" />
            @if ($facturation)
                <x-ui.stat :label="__('dashboard.kpi.billed')" :value="$facturation['facture']->format()" icon="document-currency-euro" tone="night" :trend="$graphes['facturation'] ? array_slice($graphes['facturation']['facture'], -6) : []"
                    :hint="trans_choice('factures.kpi.billed_hint', $facturation['nb'], ['count' => $facturation['nb']])" :href="route('factures.index', ['du' => today()->startOfMonth()->toDateString(), 'au' => today()->endOfMonth()->toDateString()])" />
                <x-ui.stat :label="__('dashboard.kpi.unpaid')" :value="$facturation['impayes']->format()" icon="exclamation-triangle" :tone="$facturation['retard'] ? 'danger' : 'amber'"
                    :hint="$facturation['retard'] ? trans_choice('dashboard.kpi.unpaid_late', $facturation['retard'], ['count' => $facturation['retard']]) : trans_choice('factures.kpi.rest_hint', $facturation['ouvertes'], ['count' => $facturation['ouvertes']])"
                    :href="route('factures.index', ['statut' => $facturation['retard'] ? 'retard' : 'ouvertes'])" />
            @endif
            @if ($effets)
                <x-ui.stat :label="__('dashboard.kpi.effects')" :value="$effets['montant']->format()" icon="credit-card" :tone="$effets['retard'] > 0 ? 'danger' : 'amber'"
                    :hint="$effets['retard'] > 0
                        ? trans_choice('dashboard.kpi.effects_late', $effets['retard'], ['count' => $effets['retard'], 'nombre' => $effets['nombre'], 'montant' => $effets['montant_retard']->format()])
                        : trans_choice('dashboard.kpi.effects_hint', $effets['nombre'], ['count' => $effets['nombre']])"
                    :href="route('effets.index', $effets['retard'] > 0 ? ['etat' => 'retard'] : [])" />
            @endif
            @if ($retenues)
                <x-ui.stat :label="__('dashboard.kpi.withholding')" :value="$retenues['montant']->format()" icon="receipt-percent" :tone="$retenues['nombre'] > 0 ? 'amber' : 'success'"
                    :hint="trans_choice('tresorerie.retenues.kpi.pending_hint', $retenues['nombre'], ['count' => $retenues['nombre']])"
                    :href="route('retenues.index')" />
            @endif

            @if ($dossiers)
                <x-ui.stat :label="__('dossiers.dashboard.incomplete')" :value="(string) $dossiers['incomplets']" icon="folder-open" :tone="$dossiers['incomplets'] + $dossiers['attente'] > 0 ? 'amber' : 'success'"
                    :hint="__('dossiers.dashboard.hint', ['attente' => $dossiers['attente'], 'renouveler' => $dossiers['renouveler']])"
                    :href="route('dossiers.index', $dossiers['attente'] > 0 ? ['vue' => 'a_valider'] : [])" />
            @endif

            @if ($visiteurs)
                <x-ui.stat :label="__('visiteurs.dashboard.label')" :value="(string) $visiteurs['presents']" icon="identification" :tone="$visiteurs['presents'] > 0 ? 'amber' : 'success'"
                    :hint="__('visiteurs.dashboard.hint', ['attendus' => $visiteurs['attendus']])"
                    :href="route('visiteurs.index')" />
            @endif

            @if ($demandes)
                <x-ui.stat :label="__('demandes.dashboard.label')" :value="(string) $demandes['ouvertes']" icon="wrench-screwdriver" :tone="$demandes['retard'] > 0 ? 'danger' : ($demandes['ouvertes'] > 0 ? 'amber' : 'success')"
                    :hint="__('demandes.dashboard.hint', ['retard' => $demandes['retard']])"
                    :href="route('demandes.index', $demandes['retard'] > 0 ? ['vue' => 'retard'] : [])" />
            @endif

            @if ($graphes['facturation'])
                <x-ui.card :title="__('dashboard.charts.billing')" :description="__('dashboard.charts.billing_hint')" class="sm:col-span-2">
                    <x-ui.chart type="bar" unit="money" :height="290" :label="__('dashboard.charts.billing')"
                        :categories="$graphes['facturation']['categories']"
                        :series="[
                            ['name' => __('dashboard.charts.billed'), 'data' => array_map(fn ($v) => $v / 1000, $graphes['facturation']['facture'])],
                            ['name' => __('dashboard.charts.cashed'), 'data' => array_map(fn ($v) => $v / 1000, $graphes['facturation']['encaisse'])],
                        ]"
                        :colors="['night', 'primary']" />
                </x-ui.card>
            @endif

            @if ($aRegler !== null)
                <x-ui.card :title="__('dashboard.to_pay.title')" :description="__('dashboard.to_pay.description')" :padding="false" class="sm:col-span-2">
                    @if ($aRegler->isEmpty())
                        <x-ui.empty-state :title="__('dashboard.to_pay.empty')" illustration="invoice" class="py-8" />
                    @else
                        <ul class="divide-y divide-slate-100 dark:divide-white/6">
                            @foreach ($aRegler as $f)
                                <li wire:key="ar-{{ $f->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                                    <div class="min-w-0">
                                        <a href="{{ route('factures.show', $f) }}" wire:navigate class="font-mono font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $f->numero }}</a>@if ($f->estMemoire()) <x-ui.badge color="info">{{ __('factures.memoire.short') }}</x-ui.badge>@endif
                                        <span class="text-ink dark:text-slate-200"> · {{ $f->client->raison_sociale }}</span>
                                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('factures.due_on', ['date' => \App\Support\Fmt::date($f->echeance)]) }}</p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <x-ui.badge :color="$f->statutColor()" dot>{{ $f->estEnRetard() ? $f->statutLabel() : $f->statut->label() }}</x-ui.badge>
                                        <span class="w-28 text-right font-semibold tabular">@money($f->reste())</span>
                                        @can('pay', $f)
                                            <x-ui.button variant="soft" size="sm" icon="banknotes" :href="route('factures.show', ['facture' => $f, 'regler' => 1])" wire:navigate>{{ __('factures.pay') }}</x-ui.button>
                                        @endcan
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('factures.index', ['statut' => 'ouvertes']) }}" wire:navigate class="block border-t border-slate-100 px-5 py-2.5 text-center text-sm font-medium text-primary-700 hover:bg-slate-50 dark:border-white/6 dark:text-primary-300 dark:hover:bg-white/3">{{ __('dashboard.to_pay.all') }}</a>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-6">
        @if ($graphes['modes'] !== null)
            <x-ui.card :title="__('dashboard.charts.modes')" :description="__('dashboard.charts.modes_hint')">
                <x-ui.chart type="donut" unit="money" :height="300" :label="__('dashboard.charts.modes')"
                    :labels="array_keys($graphes['modes'])" :series="array_map(fn ($v) => $v / 1000, array_values($graphes['modes']))"
                    :colors="['primary', 'night', 'amber', 'green', '#7C3AED', 'slate']" :total-label="__('dashboard.charts.total')" />
            </x-ui.card>
        @endif
        @if ($graphes['occupation'])
            <x-ui.card :title="__('dashboard.charts.occupancy')" :description="__('dashboard.charts.occupancy_hint')">
                <x-ui.chart type="area" unit="percent" :height="220" :label="__('dashboard.charts.occupancy')"
                    :categories="$graphes['occupation']['categories']"
                    :series="[['name' => __('dashboard.charts.occupancy_rate'), 'data' => $graphes['occupation']['taux']]]"
                    :colors="['green']" />
            </x-ui.card>
        @endif

        {{-- Mise en route --}}
        @if (collect($steps)->contains('done', false))
        <x-ui.card :title="__('dashboard.steps.title')" :description="__('dashboard.steps.description')">
            <ol class="space-y-3">
                @foreach ($steps as $step)
                    <li class="flex items-start gap-3">
                        <span @class([
                            'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full',
                            'bg-emerald-100 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300' => $step['done'],
                            'bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-200' => ! $step['done'],
                        ])>
                            @if ($step['done'])<x-heroicon-m-check class="size-4" aria-hidden="true" />@else<x-heroicon-m-ellipsis-horizontal class="size-4" aria-hidden="true" />@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            @if ($step['route'] && ! $step['done'])
                                <a href="{{ $step['route'] }}" wire:navigate class="text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $step['label'] }}</a>
                            @else
                                <p @class(['text-sm font-semibold', 'text-ink-muted line-through dark:text-slate-500' => $step['done'], 'text-ink dark:text-white' => ! $step['done']])>{{ $step['label'] }}</p>
                            @endif
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ $step['hint'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-ui.card>
        @endif
        </div>
    </div>
</div>
