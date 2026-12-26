<?php

namespace App\Livewire\Depenses;

use App\Enums\ModeReglement;
use App\Enums\Permission;
use App\Livewire\Concerns\SaisitRetenue;
use App\Livewire\Concerns\Toasts;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\Fournisseur;
use App\Rules\MoneyAmount;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Support\Money;
use App\Support\RetenueSource;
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
    use SaisitRetenue, Toasts, WithFileUploads;

    /** Taux proposés, en centièmes de % ; « libre » : TVA saisie, telle qu'écrite sur la facture. */
    public const TAUX = ['1900', '1300', '700', '0', 'libre'];

    public const LIGNES_MAX = 8;

    public bool $ouvert = false;

    public ?int $depenseId = null;

    public bool $brouillon = false;

    public string $fournisseur_id = '';

    public string $categorie_id = '';

    public string $libelle = '';

    public string $numero_piece = '';

    public string $date = '';

    public string $echeance = '';

    /** Montant saisi : « ttc » (total payé, timbre compris ; un seul taux) ou « ht ». */
    public string $base = 'ttc';

    public const LIGNE = ['montant' => '', 'taux' => '1900', 'tva' => ''];

    /**
     * Une ligne par taux de TVA de la facture.
     *
     * @var array<int, array{montant?: string, taux?: string, tva?: string}>
     */
    public array $lignes = [self::LIGNE];

    public bool $avecTimbre = false;

    public string $timbre = '1';

    public bool $tva_deductible = true;

    public string $note = '';

    /** Retenue déjà opérée : elle ne se change plus ici. */
    public bool $retenueOperee = false;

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
        $this->lignes = array_map(fn (array $l) => [
            'montant' => $l['ht']->toInput(), 'tva' => $l['tva']->toInput(),
            // Total payé réparti au millime près : la TVA enregistrée est reprise telle quelle.
            'taux' => $l['taux'] !== null && $l['ht']->percent($l['taux'])->equals($l['tva']) ? (string) $l['taux'] : 'libre',
        ], $d->ventilation());
        $this->avecTimbre = $d->timbre->isPositive();
        $this->timbre = $this->avecTimbre ? $d->timbre->toInput() : '1';
        $this->tva_deductible = $d->tva_deductible;
        $this->note = (string) $d->note;
        $this->remplirRetenue($d->rs_taux, $d->rs_base, $d->rs_code);
        $this->retenueOperee = $d->paiements()->retenues()->exists();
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
        return (string) (MontantsDepense::tauxDe($ht, $tva) ?? 'libre');
    }

    /** Le fournisseur propose sa catégorie et sa retenue à la source habituelles. */
    public function updatedFournisseurId(): void
    {
        $f = Fournisseur::query()->find((int) $this->fournisseur_id);
        $categorie = $f?->categorie_id;
        if (! $this->retenueOperee) {
            $this->remplirRetenue($f?->rs_taux, $f?->rs_base, $f?->rs_code);
        }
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
            if ($this->depenseId === null && count($this->lignes) === 1) {
                $this->lignes[0]['taux'] = $c->tva_deductible ? '1900' : '0';
            }
        }
    }

    public function updatedLignes(): void
    {
        if (in_array('libre', array_column($this->lignes, 'taux'), true)) {
            $this->base = 'ht';
        }
    }

    public function ajouterLigne(): void
    {
        if (count($this->lignes) >= self::LIGNES_MAX) {
            return;
        }
        // Avec plusieurs taux, la saisie se fait en HT : le total déjà saisi est converti.
        if ($this->base === 'ttc') {
            $m = $this->montants();
            $this->base = 'ht';
            if ($m !== null) {
                $this->lignes[0]['montant'] = $m->ht->toInput();
            }
        }
        $pris = array_column($this->lignes, 'taux');
        $libre = array_values(array_diff(['1900', '1300', '700', '0'], $pris))[0] ?? '1900';
        $this->lignes[] = ['taux' => $libre] + self::LIGNE;
    }

    public function retirerLigne(int $i): void
    {
        if (count($this->lignes) > 1 && isset($this->lignes[$i])) {
            unset($this->lignes[$i]);
            $this->lignes = array_values($this->lignes);
            $this->resetErrorBag();
        }
    }

    /** Montants d'après la saisie, ou null tant qu'elle est incomplète. */
    public function montants(): ?MontantsDepense
    {
        $timbre = $this->avecTimbre ? Money::tryParse($this->timbre) : Money::zero();
        if ($timbre === null || $this->lignes === []) {
            return null;
        }
        $saisie = [];
        foreach ($this->lignes as $l) {
            $montant = Money::tryParse($l['montant'] ?? '');
            $taux = $l['taux'] ?? '';
            if ($montant === null || ! in_array($taux, self::TAUX, true)) {
                return null;
            }
            $tva = $taux === 'libre' ? Money::tryParse(($l['tva'] ?? '') === '' ? '0' : $l['tva']) : Money::zero();
            if ($tva === null) {
                return null;
            }
            $saisie[] = ['ht' => $montant, 'taux' => $taux === 'libre' ? null : (int) $taux, 'tva' => $tva];
        }
        if ($this->base === 'ttc' && count($saisie) === 1 && $saisie[0]['taux'] !== null) {
            return $timbre->greaterThan($saisie[0]['ht']) ? null : MontantsDepense::duTotal($saisie[0]['ht'], $saisie[0]['taux'], $timbre);
        }

        return MontantsDepense::parTaux($saisie, $timbre);
    }

    /** Montant retenu d'après la saisie. */
    public function montantRetenue(?MontantsDepense $m): Money
    {
        $choix = $this->choixRetenue();

        return $m === null || $choix === null ? Money::zero() : ($choix['base'] === RetenueSource::TVA ? $m->tva : $m->ht->plus($m->tva))->percent($choix['taux']);
    }

    public function enregistrer(Depenses $depenses): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $mode = ModeReglement::tryFrom($this->mode);
        $payee = $this->payee && $this->depenseId === null;
        $this->validate([
            'fournisseur_id' => [$this->retenir && ! $this->retenueOperee ? 'required' : 'nullable', Rule::exists('fournisseurs', 'id')],
            'categorie_id' => ['required', Rule::exists('depense_categories', 'id')],
            'libelle' => ['required', 'string', 'max:160'],
            'numero_piece' => ['nullable', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d', ...($payee ? ['before_or_equal:today'] : [])],
            'echeance' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'base' => ['required', 'in:ttc,ht'],
            'lignes' => ['required', 'array', 'min:1', 'max:'.self::LIGNES_MAX],
            'lignes.*.montant' => ['required', new MoneyAmount(1, 1_000_000_000_000)],
            'lignes.*.taux' => ['required', Rule::in(self::TAUX)],
            'lignes.*.tva' => ['nullable', 'required_if:lignes.*.taux,libre', new MoneyAmount(0, 1_000_000_000_000)],
            'timbre' => [$this->avecTimbre ? 'required' : 'nullable', new MoneyAmount(0, 100_000)],
            'note' => ['nullable', 'string', 'max:500'],
            ...($this->retenueOperee ? [] : $this->reglesRetenue()),
            'mode' => ['required', Rule::in(array_map(fn (ModeReglement $m) => $m->value, self::modesDirects()))],
            'numero' => [$payee && $mode?->exigeNumero() ? 'required' : 'nullable', 'string', 'max:30'],
            'fichiers' => ['array', 'max:10'],
            'fichiers.*' => ['file', 'max:'.Depenses::TAILLE_MAX_KO, 'extensions:'.implode(',', Depenses::TYPES_FICHIERS)],
        ], ['fournisseur_id.required' => __('depenses.errors.withholding_supplier'), 'date.before_or_equal' => __('factures.errors.date_future'), 'lignes.*.tva.required_if' => __('depenses.errors.vat_required'), 'fichiers.*.extensions' => __('dossiers.errors.format')], __('depenses.fields') + ['fichiers.*' => __('depenses.fields.fichiers'), 'lignes.*.montant' => __('depenses.fields.montant'),
            'lignes.*.taux' => __('depenses.fields.taux'), 'lignes.*.tva' => __('depenses.fields.tva')]);

        $m = $this->montants();
        if ($m === null) {
            $this->addError('lignes', __('depenses.errors.stamp'));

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
                ] + ($this->retenueOperee ? [] : $this->donneesRetenue()), $m, $depense);
                if ($payee && $mode !== null) {
                    $depenses->payer($depense, ['date' => $date, 'mode' => $mode, 'montant' => $depense->net->minus($depense->retenuePrevue()), 'numero' => trim($this->numero) ?: null] + $this->donneesRetenue());
                }

                return $depense;
            });
        } catch (DomainException $e) {
            $this->addError('lignes', $e->getMessage());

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
        $m = $this->montants();
        $sousSeuil = $m !== null && str_starts_with($this->rs_code, 'RS7_') && $m->ht->plus($m->tva)->millimes < (int) config('tej.seuil_achats');

        return view('livewire.depenses.formulaire-depense', [
            'm' => $m,
            'montantRetenue' => $this->montantRetenue($m),
            'sousSeuil' => $sousSeuil,
            'fournisseurs' => $this->ouvert ? Fournisseur::query()->where(fn ($q) => $q->where('actif', true)->orWhere('id', (int) $this->fournisseur_id))->orderBy('nom')->get(['id', 'nom']) : collect(),
            'categories' => $this->ouvert ? DepenseCategorie::query()->where(fn ($q) => $q->where('actif', true)->orWhere('id', (int) $this->categorie_id))->orderBy('position')->orderBy('nom')->get(['id', 'nom', 'compte']) : collect(),
            'modes' => self::modesDirects(),
        ]);
    }
}
