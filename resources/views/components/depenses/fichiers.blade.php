{{-- Choix de justificatifs (photo ou PDF). Usage : <x-depenses.fichiers id="…" model="fichiers" /> --}}
@props(['id', 'model' => 'fichiers'])
<input id="{{ $id }}" type="file" multiple wire:model="{{ $model }}" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
    class="block w-full text-sm text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100 dark:text-slate-300 dark:file:bg-primary-400/10 dark:file:text-primary-200" />
<div wire:loading wire:target="{{ $model }}" class="mt-1 text-xs text-ink-muted" role="status">{{ __('ui.loading') }}</div>
@error($model.'.*')<p class="mt-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
