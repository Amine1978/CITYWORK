<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Enums\StatutDepense;
use App\Livewire\Concerns\SaisitRetenue;
use App\Livewire\Concerns\Toasts;
use App\Models\DepenseCategorie;
use App\Models\Fournisseur;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Fournisseurs')]
class FournisseursIndex extends Component
{
    use SaisitRetenue, Toasts, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $ouvert = false;

    public ?int $fournisseurId = null;

    public string $nom = '';

    public string $matricule_fiscal = '';

    public string $compte_comptable = '';

    public string $contact = '';

    public string $telephone = '';

    public string $email = '';

    public string $adresse = '';

    public string $categorie_id = '';

    public string $personne = '';

    public string $date_naissance = '';

    /** Fiche à ouvrir en arrivant (lien depuis la déclaration TEJ). */
    #[Url(except: '')]
    public string $fiche = '';

    public function mount(): void
    {
        $this->authorize(Permission::DepensesVoir->value);
        if (ctype_digit($this->fiche) && auth()->user()->can(Permission::DepensesGerer->value) && Fournisseur::query()->whereKey((int) $this->fiche)->exists()) {
            $this->modifier((int) $this->fiche);
        }
        $this->fiche = '';
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function nouveau(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->resetExcept('search');
        $this->resetErrorBag();
        $this->compte_comptable = Fournisseur::compteSuivant();
        $this->ouvert = true;
    }

    public function modifier(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $f = Fournisseur::query()->findOrFail($id);
        $this->resetExcept('search');
        $this->resetErrorBag();
        $this->fournisseurId = $f->id;
        foreach (['nom', 'matricule_fiscal', 'compte_comptable', 'contact', 'telephone', 'email', 'adresse', 'categorie_id', 'personne'] as $champ) {
            $this->{$champ} = (string) $f->{$champ};
        }
        $this->date_naissance = (string) $f->date_naissance?->toDateString();
        $this->remplirRetenue($f->rs_taux, $f->rs_base, $f->rs_code);
        $this->ouvert = true;
    }

    public function enregistrer(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $prefixe = (string) config('citywork.compte_fournisseur_prefixe');
        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:120', Rule::unique('fournisseurs', 'nom')->ignore($this->fournisseurId)],
            'matricule_fiscal' => ['nullable', 'string', 'max:40'],
            'compte_comptable' => ['required', 'regex:/^'.$prefixe.'[0-9A-Za-z]{1,16}$/', Rule::unique('fournisseurs', 'compte_comptable')->ignore($this->fournisseurId)],
            'contact' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'categorie_id' => ['nullable', Rule::exists('depense_categories', 'id')],
            'personne' => ['nullable', 'in:PM,PP'],
            'date_naissance' => ['nullable', 'date_format:Y-m-d', 'before:today'],
        ] + $this->reglesRetenue(), ['compte_comptable.regex' => __('depenses.fournisseurs.account_format', ['prefixe' => $prefixe])], __('depenses.fields'));

        unset($donnees['rs_code'], $donnees['retenue']);
        $fournisseur = $this->fournisseurId !== null ? Fournisseur::query()->findOrFail($this->fournisseurId) : new Fournisseur;
        $fournisseur->fill(array_map(fn (?string $v) => trim((string) $v) ?: null, $donnees) + $this->donneesRetenue())->save();
        $this->ouvert = false;
        $this->toast('success', __('depenses.fournisseurs.saved'), $this->nom);
    }

    public function basculer(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $f = Fournisseur::query()->findOrFail($id);
        $f->update(['actif' => ! $f->actif]);
    }

    public function supprimer(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $f = Fournisseur::query()->findOrFail($id);
        if ($f->depenses()->exists() || $f->recurrentes()->exists()) {
            $this->toast('error', __('depenses.fournisseurs.used'));

            return;
        }
        $f->delete();
        $this->toast('success', __('depenses.fournisseurs.deleted'));
    }

    public function render(): View
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
        $ouverts = "'".implode("','", StatutDepense::ouverts())."'";
        $fournisseurs = Fournisseur::query()->with('categorie:id,nom')
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('nom', 'like', $like)->orWhere('compte_comptable', 'like', $like)->orWhere('contact', 'like', $like)))
            ->orderByDesc('actif')->orderBy('nom')->paginate(20);
        $annee = today()->startOfYear()->toDateString();
        $soldes = DB::table('depenses')->whereIn('fournisseur_id', $fournisseurs->pluck('id'))->where('statut', '!=', StatutDepense::Brouillon->value)
            ->selectRaw("fournisseur_id, count(*) as n, sum(case when date >= ? then net else 0 end) as annee, sum(case when statut in ($ouverts) then net - montant_regle else 0 end) as reste", [$annee])
            ->groupBy('fournisseur_id')->get()->keyBy('fournisseur_id');

        return view('livewire.depenses.fournisseurs-index', [
            'fournisseurs' => $fournisseurs,
            'soldes' => $soldes->map(fn ($s) => ['nombre' => (int) $s->n, 'annee' => Money::ofMillimes((int) $s->annee), 'reste' => Money::ofMillimes((int) $s->reste)]),
            'categories' => DepenseCategorie::query()->actives()->get(['id', 'nom']),
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ]);
    }
}
