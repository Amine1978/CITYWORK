{{-- Option « Facturer maintenant » (création d'un client, renouvellement) : $mois, $model, $jusqua, $actif. --}}
<div class="mt-5 rounded-xl border border-slate-200 p-4 dark:border-white/10">
    <x-ui.checkbox :id="$model.'-cb'" wire:model.live="{{ $model }}" :label="__('factures.avance.now')" :description="__('factures.avance.now_hint')" />
    @if ($actif && $mois !== [])
        <x-ui.field :label="__('factures.avance.now_until')" :for="$jusqua.'-select'" :error="$jusqua" class="mt-3 max-w-64">
            <x-ui.select :id="$jusqua.'-select'" wire:model.live="{{ $jusqua }}">
                @foreach ($mois as $m)
                    <option value="{{ $m }}">{{ \App\Support\Fmt::mois($m) }}</option>
                @endforeach
            </x-ui.select>
        </x-ui.field>
    @endif
</div>
