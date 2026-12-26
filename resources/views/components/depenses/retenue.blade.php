{{-- Case « Retenue à la source », nature TEJ et taux (trait SaisitRetenue). --}}
@props(['retenir', 'code' => '', 'prefixe' => 'rs', 'label' => null, 'description' => null])
<div class="space-y-4 rounded-xl bg-slate-50 p-4 dark:bg-white/4">
    <x-ui.checkbox :id="$prefixe.'-retenir'" wire:model.live="retenir" :label="$label ?? __('depenses.fields.retenue')" :description="$description" />
    @if ($retenir)
        <x-ui.field :label="__('tej.nature')" :for="$prefixe.'-code'" error="rs_code" required>
            <x-ui.select :id="$prefixe.'-code'" wire:model.live="rs_code">
                <option value="">{{ __('depenses.choose') }}</option>
                @foreach (\App\Support\Tej::groupes() as $groupe => $codes)
                    <optgroup label="{{ $groupe }}">@foreach ($codes as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach</optgroup>
                @endforeach
            </x-ui.select>
        </x-ui.field>
        <x-ui.field :label="__('tej.taux')" :for="$prefixe.'-taux'" error="retenue" :hint="$code !== '' && $code !== \App\Support\Tej::HORS_FICHIER ? __('tej.code_hint', ['code' => $code]) : null" required>
            <x-ui.select :id="$prefixe.'-taux'" wire:model.live="retenue">
                <option value="">{{ __('depenses.choose') }}</option>
                @foreach (\App\Support\Tej::options() as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        {{ $slot }}
    @endif
</div>
