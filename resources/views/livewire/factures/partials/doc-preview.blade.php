{{--
    Aperçu d'une pièce avec sélecteur de modèle et impression.
    Variables : $doc (App\Support\Documents), $modeleCourant (ModeleFacture),
    $telechargements (facultatif : liens pdf et docx).
--}}
<section class="card overflow-hidden print:border-0 print:shadow-none" aria-label="{{ $doc['title'] }}">
    <div class="no-print flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 dark:border-white/6">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2">
                <span class="text-sm text-ink-muted dark:text-slate-400" id="modele-label">{{ __('factures.model') }}</span>
                <div class="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-white/5" role="radiogroup" aria-labelledby="modele-label">
                    @foreach (\App\Enums\ModeleFacture::cases() as $m)
                        <button type="button" role="radio" aria-checked="{{ $modeleCourant === $m ? 'true' : 'false' }}" wire:click="$set('modele', '{{ $m->value }}')"
                            @class([
                                'rounded-lg px-3 py-1 text-sm font-medium transition duration-150',
                                'bg-white text-ink shadow-xs dark:bg-white/15 dark:text-white' => $modeleCourant === $m,
                                'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $modeleCourant !== $m,
                            ])>{{ $m->label() }}</button>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button variant="secondary" size="sm" icon="printer" x-on:click="window.print()">{{ __('factures.print') }}</x-ui.button>
            @isset($telechargements)
                @include('documents.partials.telecharger', ['liens' => $telechargements])
            @endisset
        </div>
    </div>
    <div class="overflow-x-auto bg-slate-100/70 p-3 sm:p-6 print:bg-white print:p-0 dark:bg-black/20" wire:loading.class="opacity-70" wire:target="modele">
        <div class="min-w-[640px] rounded-lg shadow-soft print:min-w-0 print:shadow-none">
            @include('documents.piece', ['doc' => $doc])
        </div>
    </div>
</section>
