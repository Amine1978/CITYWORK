{{-- Erreurs d'un texte de modèle ($erreurs : liste de messages, $id : identifiant du champ). --}}
@if (! empty($erreurs))
    <ul id="{{ $id }}-erreurs" class="mt-1.5 space-y-0.5 text-xs font-medium text-red-700 dark:text-red-300" role="alert">
        @foreach ($erreurs as $message)
            <li class="flex items-start gap-1"><x-heroicon-m-exclamation-circle class="size-4 shrink-0" aria-hidden="true" />{{ $message }}</li>
        @endforeach
    </ul>
@endif
