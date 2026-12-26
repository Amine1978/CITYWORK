<?php

namespace App\Livewire\Depenses;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\Fournisseur;
use App\Rules\MoneyAmount;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Tiroir de saisie d'une dépense : nouvelle, modifiée, ou préparée à confirmer. Une dépense
 * déjà payée (petit achat en espèces) s'enregistre avec son paiement en une seule fois.
 */
class FormulaireDepense extends Component
{
    use Toasts, WithFileUploads;

    /** Taux proposés, en centièmes de % ; « libre » : TVA saisie (plusieurs taux sur la facture). */
    public const TAUX = ['1900', '1300', '700', '0', 'libre'];

    public bool $ouvert = false;

    public ?int $depenseId = null;

    public bool $brouillon = false;

    public string $fournisseur_id = '';

    public string $categorie_id = '';

    public string $libelle = '';

    public string $numero_piece = '';

    public string $date = '';

    public string $echeance = '';

    /** Montant saisi : « ttc » (total payé, timbre compris) ou « ht ». */
    public string $base = 'ttc';

    public string $montant = '';

    public string $taux = '1900';

    public string $tva = '';

    public bool $avecTimbre = false;

    public string $timbre = '1';

    public bool $tva_deductible = true;

    public string $note = '';

    // Déjà payée.
    public bool $payee = false;

    public string $mode = 'especes';

    public string $numero = '';

    /** @var array<int, UploadedFile> */
    public array $fichiers = [];

    #[On('depense-nouvelle')]
    public function nouvelle(?int $fournisseur = null): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->vider();
        $this->date = today()->toDateString();
        if ($fournisseur !== null) {
            $this->fournisseur_id = (string) $fournisseur;
            $this->updatedFournisseurId();
        }
        $this->ouvert = true;
    }

    #[On('depense-modifier')]
    public function modifier(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $d = Depense::query()->findOrFail($id);
        $this->vider();
        $this->depenseId = $d->id;
        $this->brouillon = $d->estBrouillon();
        $this->fournisseur_id = (string) ($d->fournisseur_id ?? '');
        $this->categorie_id = (string) $d->categorie_id;
        $this->libelle = $d->libelle;
        $this->numero_piece = (string) $d->numero_piece;
        $this->date = $d->date->toDateString();
        $this->echeance = $d->echeance->toDateString();
        $this->base = 'ht';
        $this->montant = $d->total_ht->toInput();
        $this->taux = self::tauxDe($d->total_ht, $d->tva);
        $this->tva = $d->tva->toInput();
        $this->avecTimbre = $d->timbre->isPositive();
        $this->timbre = $this->avecTimbre ? $d->timbre->toInput() : '1';
        $this->tva_deductible = $d->tva_deductible;
        $this->note = (string) $d->note;
        $this->ouvert = true;
    }

    private function vider(): void
    {
        $this->reset();
        $this->resetErrorBag();
    }

    /** Taux qui redonne exactement cette TVA, sinon « libre ». */
    public static function tauxDe(Money $ht, Money $tva): string
    {
        foreach (self::TAUX as $t) {
            if ($t !== 'libre' && $ht->percent((int) $t)->equals($tva)) {
                return $t;
            }
        }

        return 'libre';
    }

    /** Le fournisseur propose sa catégorie habituelle. */
    public function updatedFournisseurId(): void
    {
        $categorie = Fournisseur::query()->find((int) $this->fournisseur_id)?->categorie_id;
        if ($categorie !== null && $this->categorie_id === '') {
            $this->categorie_id = (string) $categorie;
            $this->updatedCategorieId();
        }
    }

    public function updatedCategorieId(): void
    {
        $c = DepenseCategorie::query()->find((int) $this->categorie_id);
        if ($c !== null) {
            $this->tva_deductible = $c->tva_deductible;
            if ($this->depenseId === null) {
                $this->taux = $c->tva_deductible ? '1900' : '0';
            }
        }
    }

    public function updatedTaux(): void
    {
        if ($this->taux === 'libre') {
            $this->base = 'ht';
        }
    }

    /** Montants d'après la saisie, ou null tant qu'elle est incomplète. */
    public function montants(): ?MontantsDepense
    {
        $montant = Money::tryParse($this->montant);
        $timbre = $this->avecTimbre ? Money::tryParse($this->timbre) : Money::zero();
        if ($montant === null || $timbre === null || ! in_array($this->taux, self::TAUX, true)) {
            return null;
        }
        if ($this->taux === 'libre') {
            $tva = Money::tryParse($this->tva === '' ? '0' : $this->tva);

            return $tva === null ? null : new MontantsDepense($montant, $tva, $timbre);
        }
        if ($this->base === 'ht') {
            return MontantsDepense::duHt($montant, (int) $this->taux, $timbre);
        }

        return $timbre->greaterThan($montant) ? null : MontantsDepense::duTotal($montant, (int) $this->taux, $timbre);
    }

    public function enregistrer(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $mode = ModeReglement::tryFrom($this->mode);
        $payee = $this->payee && $this->depenseId === null;
        $this->validate([
            'fournisseur_id' => ['nullable', Rule::exists('fournisseurs', 'id')],
            'categorie_id' => ['required', Rule::exists('depense_categories', 'id')],
            'libelle' => ['required', 'string', 'max:160'],
            'numero_piece' => ['nullable', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d', ...($payee ? ['before_or_equal:today'] : [])],
            'echeance' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'base' => ['required', 'in:ttc,ht'],
            'montant' => ['required', new MoneyAmount(1, 1_000_000_000_000)],
            'taux' => ['required', Rule::in(self::TAUX)],
            'tva' => [$this->taux === 'libre' ? 'required' : 'nullable', new MoneyAmount(0, 1_000_000_000_000)],
            'timbre' => [$this->avecTimbre ? 'required' : 'nullable', new MoneyAmount(0, 100_000)],
            'note' => ['nullable', 'string', 'max:500'],
            'mode' => ['required', Rule::in(array_map(fn (ModeReglement $m) => $m->value, self::modesDirects()))],
            'numero' => [$payee && $mode?->exigeNumero() ? 'required' : 'nullable', 'string', 'max:30'],
            'fichiers' => ['array', 'max:10'],
            'fichiers.*' => ['file', 'max:'.Depenses::TAILLE_MAX_KO, 'extensions:'.implode(',', Depenses::TYPES_FICHIERS)],
        ], ['date.before_or_equal' => __('factures.errors.date_future'), 'fichiers.*.extensions' => __('dossiers.errors.format')], __('depenses.fields') + ['fichiers.*' => __('depenses.fields.fichiers')]);

        $m = $this->montants();
        if ($m === null) {
            $this->addError('montant', __('depenses.errors.stamp'));

            return;
        }
        $date = CarbonImmutable::parse($this->date);
        $depense = $this->depenseId !== null ? Depense::query()->findOrFail($this->depenseId) : null;
        try {
            $depense = DB::transaction(function () use ($depenses, $m, $date, $depense, $payee, $mode) {
                $depense = $depenses->enregistrer([
                    'fournisseur_id' => $this->fournisseur_id !== '' ? (int) $this->fournisseur_id : null,
                    'categorie_id' => (int) $this->categorie_id, 'libelle' => trim($this->libelle), 'numero_piece' => trim($this->numero_piece) ?: null,
                    'date' => $date, 'echeance' => $this->echeance !== '' ? CarbonImmutable::parse($this->echeance) : null,
                    'tva_deductible' => $this->tva_deductible, 'note' => trim($this->note) ?: null,
                ], $m, $depense);
                if ($payee && $mode !== null) {
                    $depenses->payer($depense, ['date' => $date, 'mode' => $mode, 'montant' => $depense->net, 'numero' => trim($this->numero) ?: null]);
                }

                return $depense;
            });
        } catch (DomainException $e) {
            $this->addError('montant', $e->getMessage());

            return;
        }

        // Hors transaction : un justificatif illisible ne fait pas perdre la dépense.
        foreach ($this->fichiers as $fichier) {
            try {
                $depenses->joindre($depense, $fichier);
            } catch (DomainException $e) {
                $this->toast('error', __('depenses.fields.fichiers'), $e->getMessage());
            }
        }

        $this->ouvert = false;
        $this->dispatch('depenses-changees');
        $depassement = $depenses->depassement($depense->refresh()->load('categorie'));
        if ($depassement !== null) {
            $this->toast('warning', __('depenses.saved'), __('depenses.budgets.over_toast', ['categorie' => $depense->categorie->nom, 'montant' => $depassement->format()]));
        } else {
            $this->toast('success', __('depenses.saved'), $depense->libelle.' · '.$depense->net->format());
        }
    }

    /**
     * Modes possibles quand la dépense est déjà payée ; une traite a une échéance, elle se
     * saisit depuis « Payer ».
     *
     * @return list<ModeReglement>
     */
    public static function modesDirects(): array
    {
        return array_values(array_filter(Depenses::modes(), fn (ModeReglement $m) => ! $m->exigeEcheance()));
    }

    public function render(): View
    {
        return view('livewire.depenses.formulaire-depense', [
            'm' => $this->montants(),
            'fournisseurs' => $this->ouvert ? Fournisseur::query()->where(fn ($q) => $q->where('actif', true)->orWhere('id', (int) $this->fournisseur_id))->orderBy('nom')->get(['id', 'nom']) : collect(),
            'categories' => $this->ouvert ? DepenseCategorie::query()->where(fn ($q) => $q->where('actif', true)->orWhere('id', (int) $this->categorie_id))->orderBy('position')->orderBy('nom')->get(['id', 'nom', 'compte']) : collect(),
            'modes' => self::modesDirects(),
        ]);
    }
}
