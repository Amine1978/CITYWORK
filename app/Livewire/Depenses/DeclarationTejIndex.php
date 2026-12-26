<?php

namespace App\Livewire\Depenses;

use App\Enums\Permission;
use App\Exports\RetenuesTejExport;
use App\Livewire\Concerns\Toasts;
use App\Models\DeclarationTej;
use App\Models\DepensePaiement;
use App\Services\Tej\CertificatTej;
use App\Services\Tej\DeclarationsTej;
use App\Support\Money;
use App\Support\Tej;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Retenues à la source d'un mois de paiement : contrôle, état Excel, fichier XML et dépôt TEJ.
 */
#[Title('Déclaration TEJ')]
class DeclarationTejIndex extends Component
{
    use Toasts;

    #[Url]
    public string $mois = '';

    public bool $showCode = false;

    public ?int $codeId = null;

    public string $rs_code = '';

    public bool $showDepot = false;

    public string $deposeLe = '';

    public function mount(): void
    {
        $this->authorize(Permission::DepensesVoir->value);
        if (! $this->moisValide()) {
            $this->mois = CarbonImmutable::today()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        }
    }

    private function moisValide(): bool
    {
        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->mois) === 1;
    }

    private function gerer(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        abort_unless($this->moisValide(), 422);
    }

    public function excel(DeclarationsTej $declarations): BinaryFileResponse
    {
        $this->authorize(Permission::DepensesVoir->value);
        abort_unless($this->moisValide(), 422);
        activity('exports')->withProperties(['mois' => $this->mois])->log(__('tej.exporte'));

        return Excel::download(new RetenuesTejExport($declarations->certificats($this->mois)), 'retenues-source-'.$this->mois.'.xlsx');
    }

    /** Prépare le fichier à jour du mois, puis le télécharge. */
    public function xml(DeclarationsTej $declarations): ?StreamedResponse
    {
        $this->gerer();
        try {
            $d = $declarations->preparer($this->mois);
        } catch (DomainException $e) {
            $this->toast('error', __('tej.fichier_xml'), $e->getMessage());

            return null;
        }

        return $this->envoyer($d);
    }

    public function telecharger(int $id): StreamedResponse
    {
        $this->authorize(Permission::DepensesGerer->value);

        return $this->envoyer(DeclarationTej::query()->findOrFail($id));
    }

    private function envoyer(DeclarationTej $d): StreamedResponse
    {
        activity('exports')->performedOn($d)->withProperties(['mois' => $d->mois, 'fichier' => $d->fichier])->log(__('tej.telecharge'));

        return response()->streamDownload(function () use ($d) {
            echo $d->xml;
        }, $d->fichier, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function ouvrirDepot(): void
    {
        $this->gerer();
        $this->deposeLe = today()->toDateString();
        $this->resetErrorBag();
        $this->showDepot = true;
    }

    public function marquerDepose(DeclarationsTej $declarations): void
    {
        $this->gerer();
        $this->validate(['deposeLe' => ['required', 'date_format:Y-m-d']], [], ['deposeLe' => __('tej.depose_le')]);
        $d = DeclarationsTej::preparee($this->mois);
        try {
            if ($d === null) {
                throw new DomainException(__('tej.errors.vide'));
            }
            $declarations->marquerDeposee($d, CarbonImmutable::parse($this->deposeLe));
        } catch (DomainException $e) {
            $this->addError('deposeLe', $e->getMessage());

            return;
        }
        $this->showDepot = false;
        $this->toast('success', __('tej.depot_enregistre'), $d->fichier);
    }

    public function annulerDepot(int $id, DeclarationsTej $declarations): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        try {
            $declarations->annulerDepot(DeclarationTej::query()->findOrFail($id));
            $this->toast('success', __('tej.depot_annule'));
        } catch (DomainException $e) {
            $this->toast('error', __('tej.annuler_depot'), $e->getMessage());
        }
    }

    public function ouvrirCode(int $id): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $p = DepensePaiement::query()->retenues()->findOrFail($id);
        $this->codeId = $p->id;
        $this->rs_code = (string) $p->rs_code;
        $this->resetErrorBag();
        $this->showCode = true;
    }

    public function enregistrerCode(): void
    {
        $this->authorize(Permission::DepensesGerer->value);
        $this->validate(['rs_code' => ['required', fn (string $a, mixed $v, callable $echec) => Tej::connu((string) $v) ?: $echec(__('validation.in'))]], [], ['rs_code' => __('tej.nature')]);
        DepensePaiement::query()->retenues()->findOrFail($this->codeId)->update(['rs_code' => $this->rs_code]);
        $this->showCode = false;
        $this->toast('success', __('tej.code_enregistre'));
    }

    public function render(DeclarationsTej $declarations): View
    {
        $mois = $this->moisValide() ? $this->mois : CarbonImmutable::today()->format('Y-m');
        $certificats = $declarations->certificats($mois);
        $fichier = $certificats->filter(fn (CertificatTej $c) => $c->dansFichier());
        $incomplets = $fichier->filter(fn (CertificatTej $c) => $c->problemes !== [])->count();
        $deposee = DeclarationsTej::deposee($mois);
        $preparee = DeclarationsTej::preparee($mois);
        $m = $declarations->mouvements($certificats, $deposee);
        $mouvements = array_map('count', $m);
        $reste = array_sum($mouvements) > 0;

        return view('livewire.depenses.declaration-tej-index', [
            'certificats' => $certificats, 'preparee' => $preparee, 'mouvements' => $mouvements, 'incomplets' => $incomplets,
            'statut' => match (true) {
                ! $reste => $deposee === null ? 'vide' : 'deposee',
                $incomplets > 0 => 'incomplet',
                $deposee !== null => 'rectifier',
                $preparee !== null => 'preparee',
                default => 'a_preparer',
            },
            'total' => Money::ofMillimes((int) $certificats->sum(fn (CertificatTej $c) => $c->paiement->montant->millimes)),
            'echeance' => DeclarationsTej::echeance($mois),
            'enCours' => $mois === CarbonImmutable::today()->format('Y-m'),
            'historique' => DeclarationTej::query()->where('mois', $mois)->latest('id')->get(['id', 'mois', 'acte', 'fichier', 'nombre', 'montant', 'mouvements', 'depose_le', 'updated_at']),
            'dernierDepot' => $deposee?->id,
            'peutGerer' => auth()->user()->can(Permission::DepensesGerer->value),
        ]);
    }
}
