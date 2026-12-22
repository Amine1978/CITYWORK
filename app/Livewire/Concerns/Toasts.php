<?php

namespace App\Livewire\Concerns;

trait Toasts
{
    protected function toast(string $type, string $title, string $message = ''): void
    {
        $this->dispatch('toast', type: $type, title: $title, message: $message);
    }
}
