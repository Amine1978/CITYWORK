<?php

namespace Database\Seeders;

use App\Actions\Facturation\ConvertirDevis;
use App\Actions\Facturation\CreerDevis;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Models\Client;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Facturation de démonstration, rejouée dans l'ordre chronologique (numéros continus) :
 * trois mois d'abonnements, règlements de tous les modes (dont partiels et retards),
 * un devis converti, un devis en attente, un devis expiré et un avoir.
 */
class FacturationSeeder extends Seeder
{
    private const BANQUES = ['BIAT', 'STB', 'Attijari Bank', 'Amen Bank', 'BNA', 'UIB'];

    public function run(
        FacturerAbonnements $facturer,
        EnregistrerReglement $regler,
        CreerDevis $creerDevis,
        ConvertirDevis $convertir,
        EmettreAvoir $avoir,
    ): void {
        $today = CarbonImmutable::today();
        auth()->setUser(User::query()->where('email', 'admin@citywork.tn')->firstOrFail());

        $m2 = $today->subMonthsNoOverflow(2)->startOfMonth();
        $m1 = $today->subMonthsNoOverflow(1)->startOfMonth();
        $m0 = $today->startOfMonth();
        $jourFacturation = $m0->addDays(9)->min($today);

        $client = fn (string $nom) => Client::query()->where('raison_sociale', $nom)->first();
        $formule = fn (string $nom) => Formule::query()->where('nom', $nom)->firstOrFail();

        // Mois M-2 : presque tout est réglé.
        $this->le($m2->addDay(), fn () => $facturer->handle($m2));
        $this->le($m2->addDays(4), function () use ($client, $formule, $creerDevis) {
            // Devis jamais accepté : il expire.
            if ($c = $client('Studio Médina')) {
                $f = $formule('Bureau privé');
                $du = CarbonImmutable::today()->addMonthNoOverflow()->startOfMonth();
                $creerDevis->handle($c, $f, $du, $du->addMonthsNoOverflow(12)->subDay(), 12, $f->equivalentMensuel());
            }
        });
        foreach ($this->facturesDu($m2) as $i => $facture) {
            if ($i === 2) {
                continue; // Une facture ancienne reste impayée.
            }
            $this->payer($regler, $facture, $i, $facture->date->addDays(4 + $i % 9), rapproche: $i % 4 !== 1);
        }

        // Mois M-1 : un tiers réglé, un tiers partiel, un tiers en retard.
        $this->le($m1->addDay(), fn () => $facturer->handle($m1));
        foreach ($this->facturesDu($m1) as $i => $facture) {
            $date = $facture->date->addDays(5 + $i % 7);
            match ($i % 3) {
                1 => $this->payer($regler, $facture, $i, $date),
                2 => $this->payer($regler, $facture, $i, $date, $facture->net->multiplyFraction(1, 2)),
                default => null,
            };
        }

        // Devis de salle de réunion accepté, puis converti en facture et réglé par carte.
        if ($c = $client('Carthage Legal')) {
            $devis = $this->le($m1->addDays(17), function () use ($c, $formule, $creerDevis) {
                $f = $formule('Salle de réunion (journée)');
                $du = CarbonImmutable::today()->addDays(5);

                return $creerDevis->handle($c, $f, $du, $du->addDays(2), 3, $f->prix, 'jour');
            });
            $factureDevis = $this->le($m1->addDays(21), fn () => $convertir->handle($devis));
            $regler->handle($factureDevis, ['date' => $factureDevis->date->addDays(2), 'mode' => ModeReglement::Carte, 'montant' => $factureDevis->net, 'reference' => 'TPE 0042']);
        }

        // Mois en cours : facturé le 10 (ou aujourd'hui), un quart déjà réglé.
        $this->le($jourFacturation, fn () => $facturer->handle($m0));
        foreach ($this->facturesDu($m0) as $i => $facture) {
            if ($i % 4 === 0) {
                $this->payer($regler, $facture, $i, $facture->date->addDays(1)->min($today));
            }
        }

        // Erreur de période corrigée par un avoir, puis nouvelle facture du mois.
        if ($c = $client('Hammamet Events')) {
            $fausse = Facture::query()->where('client_id', $c->id)->where('mois_actif', $m0->format('Y-m'))->first();
            if ($fausse && $fausse->montant_regle->isZero()) {
                $this->le($jourFacturation, function () use ($avoir, $fausse, $facturer, $m0, $c) {
                    $avoir->handle($fausse, 'Période de contrat erronée sur la facture.');
                    $facturer->handle($m0, $c);
                });
            }
        }

        // Devis en attente de réponse.
        if ($c = $client('Tunis Data Lab')) {
            $this->le($today->subDays(3)->max($m0), function () use ($c, $formule, $creerDevis) {
                $f = $formule('Bureau privé duo');
                $du = CarbonImmutable::today()->addMonthNoOverflow()->startOfMonth();

                return $creerDevis->handle($c, $f, $du, $du->addMonthsNoOverflow(12)->subDay(), 12, $f->equivalentMensuel());
            });
        }

        auth()->forgetUser();
    }

    /**
     * Exécute $callback comme si l'on était le $jour indiqué (à 9 h).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function le(CarbonImmutable $jour, callable $callback): mixed
    {
        Carbon::setTestNow($jour->setTime(9, 0));
        CarbonImmutable::setTestNow($jour->setTime(9, 0));

        try {
            return $callback();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    /**
     * @return list<Facture>
     */
    private function facturesDu(CarbonImmutable $mois): array
    {
        return Facture::query()->where('mois', $mois->format('Y-m'))->orderBy('numero')->get()->all();
    }

    private function payer(EnregistrerReglement $regler, Facture $facture, int $i, CarbonImmutable $date, ?Money $montant = null, bool $rapproche = false): void
    {
        $modes = [ModeReglement::Virement, ModeReglement::Cheque, ModeReglement::Especes, ModeReglement::Traite, ModeReglement::Virement, ModeReglement::Cheque];
        $mode = $modes[$i % count($modes)];

        $regler->handle($facture, [
            'date' => $date,
            'mode' => $mode,
            'montant' => $montant ?? $facture->reste(),
            'reference' => $mode === ModeReglement::Virement ? 'VIR '.$facture->numero : null,
            'numero' => $mode->exigeNumero() ? (string) (4_210_000 + $facture->id * 37) : null,
            'banque' => $mode->exigeNumero() ? self::BANQUES[$i % count(self::BANQUES)] : null,
            'echeance' => $mode === ModeReglement::Traite ? $date->addDays(30) : null,
            'rapproche_le' => $rapproche && $mode === ModeReglement::Cheque ? $date->addDays(3) : null,
        ]);
    }
}
