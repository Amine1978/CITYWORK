<?php

namespace Database\Seeders;

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Models\Facture;
use App\Models\Reglement;
use App\Models\ReleveImporte;
use App\Services\Rapprochement\LectureReleve;
use App\Services\Rapprochement\LigneBrute;
use App\Services\Rapprochement\Rapprochement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Relevé bancaire de démonstration, construit sur les règlements et factures déjà
 * créés : un chèque saisi à rapprocher, des virements à affecter, un crédit inconnu,
 * plus un débit et un autre compte écartés.
 */
class TresorerieSeeder extends Seeder
{
    public function run(Rapprochement $rapprochement): void
    {
        if (ReleveImporte::query()->exists()) {
            return;
        }

        $today = CarbonImmutable::today();
        $lignes = [];
        $position = 1;
        $ajouter = function (CarbonImmutable $date, string $libelle, ?string $ref, ?string $compte, Money $montant) use (&$lignes, &$position) {
            $lignes[] = new LigneBrute(++$position, $date, $libelle, $ref, $compte, $montant);
        };

        // Un chèque reçu et pas encore encaissé : la banque le crédite (n° sur 7 chiffres).
        $cheque = Reglement::query()->aEncaisser()->where('mode', ModeReglement::Cheque->value)->with('facture.client')->orderBy('date')->first();
        if ($cheque !== null) {
            $ajouter($cheque->date->addDays(2)->min($today), 'REMISE CHQ '.str_pad((string) $cheque->numero, 9, '0', STR_PAD_LEFT).' '.mb_strtoupper($cheque->facture->client->raison_sociale),
                str_pad((string) $cheque->numero, 9, '0', STR_PAD_LEFT), $cheque->facture->client->compte_comptable, $cheque->montant);
        }

        $ouvertes = Facture::query()->ouvertes()->with('client')->orderBy('echeance')->get();
        // Virement citant le numéro de facture, pour le reste exact.
        if ($f = $ouvertes->get(0)) {
            $ajouter($today->subDays(2), 'VIR RECU '.mb_strtoupper($f->client->raison_sociale).' REF '.$f->numero, (string) (880_000 + $f->id), $f->client->compte_comptable, $f->reste());
        }
        // Virement partiel, reconnu au compte du client seulement.
        if ($f = $ouvertes->get(1)) {
            $ajouter($today->subDays(2), 'VIREMENT PERMANENT', null, $f->client->compte_comptable, Money::ofMillimes(intdiv($f->reste()->millimes, 2)));
        }
        // Virement au nom du client, sans compte : nom et montant.
        if ($f = $ouvertes->get(2)) {
            $ajouter($today->subDay(), 'VIR '.mb_strtoupper($f->client->raison_sociale), null, '411000', $f->reste());
        }
        // Crédit sans facture identifiable.
        $ajouter($today->subDay(), 'VERSEMENT DEPLACE AGENCE', null, '411999', Money::parse('75'));

        // Effets récents, encore dans les délais : un chèque reçu il y a 3 jours, une traite à 25 jours.
        $regler = app(EnregistrerReglement::class);
        if ($f = $ouvertes->get(3)) {
            $regler->handle($f, ['date' => $today->subDays(3), 'mode' => ModeReglement::Cheque, 'montant' => Money::ofMillimes(intdiv($f->reste()->millimes, 2)),
                'numero' => (string) (5_310_000 + $f->id), 'banque' => 'BIAT']);
        }
        if ($f = $ouvertes->get(4)) {
            $regler->handle($f, ['date' => $today->subDays(5), 'mode' => ModeReglement::Traite, 'montant' => $f->reste(),
                'numero' => 'LC'.(70_000 + $f->id), 'banque' => 'Attijari Bank', 'echeance' => $today->addDays(25)]);
        }

        $rapprochement->importer(new LectureReleve($lignes, count($lignes) + 2, 1, 1), 'releve-'.$today->format('Y-m').'.xlsx', 'xlsx');
    }
}
