<?php

namespace App\Livewire\Direction;

use App\Enums\Permission;
use App\Livewire\Concerns\Toasts;
use App\Models\Objectif;
use App\Models\RapportEnvoi;
use App\Rules\MoneyAmount;
use App\Services\Direction\EnvoiRapport;
use App\Services\Direction\Objectifs;
use App\Services\Direction\PeriodeDirection;
use App\Services\Direction\RapportDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tableau de bord de direction : synthèse et objectifs, chiffre d'affaires, revenu
 * récurrent, trésorerie, occupation et commercial. Seul l'onglet affiché est calculé.
 */
#[Title('Direction')]
class DirectionIndex extends Component
{
    use Toasts;

    public const ONGLETS = ['synthese' => 'presentation-chart-line', 'resultat' => 'scale', 'revenus' => 'chart-pie', 'recurrent' => 'arrow-path-rounded-square',
        'tresorerie' => 'banknotes', 'activite' => 'building-office-2'];

    #[Url(except: '')]
    public string $mois = '';

    #[Url(except: 'annee')]
    public string $vue = 'annee';

    #[Url(except: 'synthese')]
    public string $onglet = 'synthese';

    // Tiroir des objectifs.
    public bool $showObjectifs = false;

    public int $annee = 0;

    /** @var array<string, array{ca_ht: string, occupation: string, nouveaux_clients: string}> */
    public array $saisie = [];

    public function mount(): void
    {
        $this->authorize(Permission::DirectionVoir->value);
        $this->normaliser();
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['mois', 'vue', 'onglet'], true)) {
            $this->normaliser();
        }
    }

    private function normaliser(): void
    {
        $p = PeriodeDirection::pour($this->mois, $this->vue);
        $this->mois = $p->cle();
        $this->vue = $p->vue;
        if (! array_key_exists($this->onglet, self::ONGLETS)) {
            $this->onglet = 'synthese';
        }
    }

    private function periode(): PeriodeDirection
    {
        return PeriodeDirection::pour($this->mois, $this->vue);
    }

    public function decaler(int $mois): void
    {
        $this->mois = $this->periode()->mois->addMonthsNoOverflow(max(-12, min(12, $mois)))->format('Y-m');
        $this->normaliser();
    }

    // --- Objectifs ---------------------------------------------------------------------

    public function ouvrirObjectifs(): void
    {
        $this->authorize(Permission::ObjectifsGerer->value);
        $this->chargerObjectifs($this->periode()->mois->year);
        $this->showObjectifs = true;
    }

    public function changerAnnee(int $pas): void
    {
        $this->authorize(Permission::ObjectifsGerer->value);
        $this->chargerObjectifs(max(2020, min(2098, $this->annee + ($pas < 0 ? -1 : 1))));
    }

    private function chargerObjectifs(int $annee): void
    {
        $this->resetErrorBag();
        $this->annee = $annee;
        $this->saisie = $this->enSaisie($annee, app(Objectifs::class)->annee($annee));
    }

    /**
     * @param  array<string, Objectif>  $objectifs
     * @return array<string, array{ca_ht: string, occupation: string, nouveaux_clients: string}>
     */
    private function enSaisie(int $annee, array $objectifs): array
    {
        $saisie = [];
        for ($i = 1; $i <= 12; $i++) {
            $cle = sprintf('%d-%02d', $annee, $i);
            $o = $objectifs[$cle] ?? null;
            $saisie['m'.$i] = [
                'ca_ht' => $o?->ca_ht?->toInput() ?? '',
                'occupation' => (string) ($o->occupation ?? ''),
                'nouveaux_clients' => (string) ($o->nouveaux_clients ?? ''),
            ];
        }

        return $saisie;
    }

    /** Recopie janvier sur les onze autres mois. */
    public function recopierJanvier(): void
    {
        for ($i = 2; $i <= 12; $i++) {
            $this->saisie['m'.$i] = $this->saisie['m1'];
        }
    }

    /** Reprend les objectifs de l'année précédente (à enregistrer ensuite). */
    public function reprendreAnneePrecedente(): void
    {
        $this->authorize(Permission::ObjectifsGerer->value);
        $avant = app(Objectifs::class)->annee($this->annee - 1);
        if ($avant === []) {
            $this->toast('warning', __('direction.objectifs.none_before', ['annee' => $this->annee - 1]));

            return;
        }
        $this->saisie = $this->enSaisie($this->annee - 1, $avant);
    }

    public function enregistrerObjectifs(Objectifs $objectifs): void
    {
        $this->authorize(Permission::ObjectifsGerer->value);
        $this->validate([
            'annee' => ['required', 'integer', 'between:2020,2098'],
            'saisie.*.ca_ht' => ['nullable', new MoneyAmount(0, 100_000_000_000)],
            'saisie.*.occupation' => ['nullable', 'integer', 'between:0,100'],
            'saisie.*.nouveaux_clients' => ['nullable', 'integer', 'between:0,1000'],
        ], [], [
            'saisie.*.ca_ht' => __('direction.objectifs.ca'),
            'saisie.*.occupation' => __('direction.objectifs.occupation'),
            'saisie.*.nouveaux_clients' => __('direction.objectifs.nouveaux'),
        ]);

        $entier = fn (string|int|null $v): ?int => $v === null || $v === '' ? null : (int) $v;
        $valeurs = [];
        for ($i = 1; $i <= 12; $i++) {
            $s = $this->saisie['m'.$i] ?? [];
            $valeurs[sprintf('%d-%02d', $this->annee, $i)] = [
                'ca_ht' => Money::tryParse($s['ca_ht'] ?? null),
                'occupation' => $entier($s['occupation'] ?? null),
                'nouveaux_clients' => $entier($s['nouveaux_clients'] ?? null),
            ];
        }
        $objectifs->enregistrer($valeurs);
        $this->showObjectifs = false;
        $this->toast('success', __('direction.objectifs.saved'), __('direction.objectifs.saved_text', ['annee' => $this->annee]));
    }

    // --- Envoi du rapport ----------------------------------------------------------------

    public function envoyer(EnvoiRapport $envoi): void
    {
        $this->authorize(Permission::DirectionVoir->value);
        if (EnvoiRapport::destinataires() === []) {
            $this->toast('warning', __('direction.envoi.no_recipient'), __('direction.envoi.no_recipient_text'));

            return;
        }
        $cle = 'rapport-direction:'.auth()->id();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->toast('warning', __('direction.envoi.throttled'));

            return;
        }
        RateLimiter::hit($cle, 3600);
        $r = $envoi->planifier($this->periode()->cle());
        activity('direction')->withProperties(['mois' => $r->mois])->log(__('direction.envoi.log'));
        $this->toast('success', __('direction.envoi.queued'), trans_choice('direction.envoi.queued_text', count($r->destinataires), ['count' => count($r->destinataires)]));
    }

    public function render(RapportDirection $rapport): View
    {
        $p = $this->periode();

        return view('livewire.direction.direction-index', [
            'p' => $p,
            'd' => match ($this->onglet) {
                'resultat' => $rapport->resultat($p),
                'revenus' => $rapport->revenus($p),
                'recurrent' => $rapport->recurrent($p),
                'tresorerie' => $rapport->tresorerie($p),
                'activite' => $rapport->activite($p),
                default => $rapport->synthese($p),
            },
            'destinataires' => count(EnvoiRapport::destinataires()),
            'dernierEnvoi' => RapportEnvoi::query()->latest('id')->first(),
            'moisMax' => CarbonImmutable::today()->format('Y-m'),
        ]);
    }
}
