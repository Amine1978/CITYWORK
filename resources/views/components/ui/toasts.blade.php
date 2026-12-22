{{-- Zone des notifications (store Alpine « toasts »). --}}
<div x-data class="pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:items-end sm:p-6" aria-live="polite" aria-atomic="false">
    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <div x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-[var(--shadow-lift)] animate-pop dark:border-white/10 dark:bg-[#18303a]"
            role="status">
            <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full"
                :class="{
                    'bg-emerald-50 text-emerald-600 dark:bg-emerald-400/10 dark:text-emerald-300': toast.type === 'success',
                    'bg-red-50 text-red-600 dark:bg-red-400/10 dark:text-red-300': toast.type === 'error',
                    'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300': toast.type === 'warning',
                    'bg-night-50 text-night-700 dark:bg-night-400/15 dark:text-night-200': toast.type === 'info',
                }">
                <template x-if="toast.type === 'success'"><x-heroicon-m-check class="size-4.5" /></template>
                <template x-if="toast.type === 'error'"><x-heroicon-m-x-mark class="size-4.5" /></template>
                <template x-if="toast.type === 'warning'"><x-heroicon-m-exclamation-triangle class="size-4.5" /></template>
                <template x-if="toast.type === 'info'"><x-heroicon-m-information-circle class="size-4.5" /></template>
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-ink dark:text-white" x-text="toast.title"></p>
                <p class="mt-0.5 text-sm text-ink-muted dark:text-slate-300" x-show="toast.message" x-text="toast.message"></p>
            </div>
            <button type="button" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-ink dark:hover:bg-white/10 dark:hover:text-white" x-on:click="$store.toasts.dismiss(toast.id)">
                <span class="sr-only">{{ __('ui.close') }}</span><x-heroicon-m-x-mark class="size-4" aria-hidden="true" />
            </button>
        </div>
    </template>
</div>

@if (session('toast'))
    <script>
        document.addEventListener('alpine:init', () => setTimeout(() => Alpine.store('toasts').push(@json(session('toast'))), 50));
    </script>
@endif
