<?php

namespace App\Livewire;

use App\Enums\Permission;
use App\Models\Client;
use App\Models\Depense;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\User;
use App\Support\Fmt;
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

        // Factures et devis : par numéro (« FA-2026-0012 », « 0012 ») ou par client.
        if (mb_strlen($q) >= 3 && $user->can(Permission::FacturesVoir->value)) {
            $factures = Facture::query()->search(trim($this->query))->with('client:id,raison_sociale')
                ->orderByDesc('date')->orderByDesc('id')->limit(5)->get(['id', 'numero', 'client_id', 'date', 'net']);
            if ($factures->isNotEmpty()) {
                $groups[] = ['group' => __('ui.palette.factures'), 'items' => $factures->map(fn (Facture $f) => [
                    'label' => $f->numero.' · '.$f->client->raison_sociale, 'hint' => Fmt::money($f->net),
                    'url' => route('factures.show', $f), 'icon' => 'document-currency-euro',
                ])->all()];
            }
            $devis = Devis::query()->search(trim($this->query))->with('client:id,raison_sociale')
                ->orderByDesc('date')->orderByDesc('id')->limit(3)->get(['id', 'numero', 'client_id', 'date', 'net']);
            if ($devis->isNotEmpty()) {
                $groups[] = ['group' => __('ui.palette.devis'), 'items' => $devis->map(fn (Devis $d) => [
                    'label' => $d->numero.' · '.$d->client->raison_sociale, 'hint' => Fmt::money($d->net),
                    'url' => route('devis.show', $d), 'icon' => 'clipboard-document-list',
                ])->all()];
            }
        }

        if (mb_strlen($q) >= 3 && $user->can(Permission::DepensesVoir->value)) {
            $depenses = Depense::query()->search(trim($this->query))->with('fournisseur:id,nom')
                ->orderByDesc('date')->orderByDesc('id')->limit(4)->get(['id', 'libelle', 'fournisseur_id', 'date', 'net']);
            if ($depenses->isNotEmpty()) {
                $groups[] = ['group' => __('ui.palette.depenses'), 'items' => $depenses->map(fn (Depense $d) => [
                    'label' => $d->libelle.($d->fournisseur ? ' · '.$d->fournisseur->nom : ''), 'hint' => Fmt::money($d->net),
                    'url' => route('depenses.show', $d), 'icon' => 'shopping-cart',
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
