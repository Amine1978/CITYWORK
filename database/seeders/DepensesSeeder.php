<?php

namespace Database\Seeders;

use App\Enums\ModeReglement;
use App\Models\CaisseMouvement;
use App\Models\Depense;
use App\Models\DepenseCategorie;
use App\Models\DepenseRecurrente;
use App\Models\Fournisseur;
use App\Services\Depenses\Depenses;
use App\Services\Depenses\MontantsDepense;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dépenses de démonstration : fournisseurs, budgets, récurrences, trois mois de dépenses
 * payées ou à payer, une retenue à la source et une caisse comptée.
 */
class DepensesSeeder extends Seeder
{
    public function run(): void
    {
        if (Depense::query()->exists() || Fournisseur::query()->exists()) {
            return;
        }
        $service = app(Depenses::class);
        $aujourdhui = CarbonImmutable::today();
        $mois = $aujourdhui->startOfMonth();
        $cat = DepenseCategorie::query()->pluck('id', 'nom');
        foreach (['Loyer et charges locatives' => '1800', 'Électricité, eau et gaz' => '350', 'Internet et téléphone' => '150', 'Fournitures et consommables' => '100', 'Salaires' => '1500', 'Entretien et nettoyage' => '300'] as $nom => $budget) {
            DepenseCategorie::query()->where('nom', $nom)->update(['budget_mensuel' => Money::parse($budget)->millimes]);
        }
        $f = [];
        foreach ([
            ['Immobilière du Lac', '1122334/C/A/M/000', 'Loyer et charges locatives'], ['STEG', null, 'Électricité, eau et gaz'], ['Topnet', null, 'Internet et téléphone'],
            ['Clean Pro Services', '5566778/D/A/M/000', 'Entretien et nettoyage'], ['Cabinet Mansour', '9988776/E/A/P/000', 'Honoraires'], ['Bureau Plus', null, 'Équipement et mobilier'],
        ] as [$nom, $mf, $categorie]) {
            $f[$nom] = Fournisseur::query()->create(['nom' => $nom, 'matricule_fiscal' => $mf, ...($mf !== null ? ['adresse' => 'Les Berges du Lac, 1053 Tunis', 'telephone' => '71 000 000', 'email' => 'contact@'.Str::slug($nom).'.example'] : []), 'compte_comptable' => Fournisseur::compteSuivant(), 'categorie_id' => $cat[$categorie]])->id;
        }
        // Retenues habituelles : loyer et honoraires au régime réel.
        Fournisseur::query()->whereKey($f['Immobilière du Lac'])->update(['rs_taux' => 1000, 'rs_base' => 'ttc', 'rs_code' => 'RS1_000002']);
        Fournisseur::query()->whereKey($f['Cabinet Mansour'])->update(['rs_taux' => 300, 'rs_base' => 'ttc', 'rs_code' => 'RS2_000002']);

        $saisir = function (string $libelle, string $categorie, ?string $fournisseur, string $ht, int $taux, CarbonImmutable $date, int $delai = 0, ?string $piece = null) use ($service, $cat, $f): ?Depense {
            return $date->isFuture() ? null : $service->enregistrer([
                'fournisseur_id' => $fournisseur !== null ? $f[$fournisseur] : null, 'categorie_id' => $cat[$categorie], 'libelle' => $libelle, 'numero_piece' => $piece,
                'date' => $date, 'echeance' => $date->addDays($delai), 'tva_deductible' => $taux > 0,
            ], MontantsDepense::duHt(Money::parse($ht), $taux, Money::zero()));
        };
        $payer = function (?Depense $d, ModeReglement $mode, CarbonImmutable $date, array $extra = []) use ($service): void {
            if ($d !== null && ! $date->isFuture()) {
                $retenue = isset($extra['rs_taux']) ? Depenses::retenue($d, $extra['rs_taux'], 'ttc') : Money::zero();
                $service->payer($d, $extra + ['date' => $date, 'mode' => $mode, 'montant' => $d->reste()->minus($retenue)]);
            }
        };

        CaisseMouvement::query()->create(['type' => CaisseMouvement::COMPTAGE, 'date' => $mois->subMonthsNoOverflow(2), 'montant' => Money::parse('300')]);
        for ($i = 2; $i >= 1; $i--) {
            $m = $mois->subMonthsNoOverflow($i);
            $cle = $m->format('ym');
            $payer($saisir('Loyer du centre', 'Loyer et charges locatives', 'Immobilière du Lac', '1500', 1900, $m->setDay(1), 5, 'L-'.$cle), ModeReglement::Virement, $m->setDay(4), ['rs_taux' => 1000, 'rs_base' => 'ttc', 'rs_code' => 'RS1_000002']);
            $payer($saisir('Fibre et téléphone', 'Internet et téléphone', 'Topnet', '119', 1900, $m->setDay(3), 10, 'T-'.$cle), ModeReglement::Virement, $m->setDay(10));
            $payer($saisir('Électricité', 'Électricité, eau et gaz', 'STEG', $i === 1 ? '382,500' : '298', 1900, $m->setDay(12), 15, 'S-'.$cle), ModeReglement::Cheque, $m->setDay(20), ['numero' => '000'.(120 + $i), 'banque' => 'BIAT']);
            $payer($saisir('Salaire de l’accueil', 'Salaires', null, '1350', 0, $m->endOfMonth()->startOfDay()), ModeReglement::Virement, $m->endOfMonth()->startOfDay());
            $payer($saisir('Café et produits d’accueil', 'Fournitures et consommables', null, '42,017', 1900, $m->setDay(8)), ModeReglement::Especes, $m->setDay(8));
        }
        $saisir('Nettoyage des locaux', 'Entretien et nettoyage', 'Clean Pro Services', '260', 1900, $mois->subMonthNoOverflow()->setDay(25), 7, 'CP-311');
        $saisir('Honoraires comptables du trimestre', 'Honoraires', 'Cabinet Mansour', '450', 1900, $mois, 30, 'CM-88');
        $saisir('Six chaises de bureau', 'Équipement et mobilier', 'Bureau Plus', '840', 1900, $mois->setDay(2), 30, 'BP-1042');
        $payer($saisir('Papier et cartouches', 'Fournitures et consommables', null, '96,639', 1900, $mois->setDay(3)), ModeReglement::Especes, $mois->setDay(3));

        foreach ([
            ['Loyer du centre', 'Loyer et charges locatives', 'Immobilière du Lac', '1500', 1900, 1, 5], ['Fibre et téléphone', 'Internet et téléphone', 'Topnet', '119', 1900, 3, 10],
            ['Salaire de l’accueil', 'Salaires', null, '1350', 0, 31, 0],
        ] as [$libelle, $categorie, $fournisseur, $ht, $taux, $jour, $delai]) {
            DepenseRecurrente::query()->create(['libelle' => $libelle, 'categorie_id' => $cat[$categorie], 'fournisseur_id' => $fournisseur !== null ? $f[$fournisseur] : null,
                'total_ht' => Money::parse($ht), 'tva' => Money::parse($ht)->percent($taux), 'tva_deductible' => $taux > 0, 'jour' => $jour, 'echeance_jours' => $delai, 'prochain_mois' => $mois->format('Y-m')]);
        }
        $service->preparer();
    }
}
