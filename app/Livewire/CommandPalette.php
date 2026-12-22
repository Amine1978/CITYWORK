<?php

namespace App\Livewire;

use App\Enums\Permission;
use App\Models\Client;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Palette de commandes (Ctrl+K) : pages accessibles et recherche globale.
 * Chaque module ajoute ses résultats dans results() (clients, factures…).
 */
class CommandPalette extends Component
{
    public string $query = '';

    /**
     * @return list<array{group: string, items: list<array{label: string, hint: string, url: string, icon: string}>}>
     */
    public function results(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $q = Str::lower(Str::ascii(trim($this->query)));
        $match = fn (string $text) => $q === '' || Str::contains(Str::lower(Str::ascii($text)), $q);

        $pages = [];
        foreach (Navigation::for($user) as $section) {
            foreach ($section['items'] as $item) {
                if ($match($item['label'].' '.$section['section'])) {
                    $pages[] = ['label' => $item['label'], 'hint' => $section['section'], 'url' => route($item['route']), 'icon' => $item['icon']];
                }
            }
        }
        if ($match(__('nav.profile'))) {
            $pages[] = ['label' => __('nav.profile'), 'hint' => '', 'url' => route('profile'), 'icon' => 'user-circle'];
        }

        $groups = [];
        if ($pages) {
            $groups[] = ['group' => __('ui.palette.pages'), 'items' => $pages];
        }

        if (mb_strlen($q) >= 2 && $user->can(Permission::ClientsVoir->value)) {
            $clients = Client::query()->search(trim($this->query))->orderBy('raison_sociale')->limit(6)
                ->get(['id', 'raison_sociale', 'compte_comptable', 'contact']);
            if ($clients->isNotEmpty()) {
                $groups[] = ['group' => __('ui.palette.clients'), 'items' => $clients->map(fn (Client $c) => [
                    'label' => $c->raison_sociale, 'hint' => $c->compte_comptable,
                    'url' => route('clients.show', $c), 'icon' => 'building-office',
                ])->all()];
            }
        }

        if (mb_strlen($q) >= 2 && $user->can(Permission::UtilisateursGerer->value)) {
            $users = User::query()
                ->where(fn ($w) => $w->where('name', 'like', '%'.$this->query.'%')->orWhere('email', 'like', '%'.$this->query.'%'))
                ->limit(5)->get(['id', 'name', 'email']);
            if ($users->isNotEmpty()) {
                $groups[] = ['group' => __('ui.palette.users'), 'items' => $users->map(fn (User $u) => [
                    'label' => $u->name, 'hint' => $u->email,
                    'url' => route('users.index', ['q' => $u->email]), 'icon' => 'user',
                ])->all()];
            }
        }

        return $groups;
    }

    public function render(): View
    {
        return view('livewire.command-palette', ['groups' => $this->results()]);
    }
}
