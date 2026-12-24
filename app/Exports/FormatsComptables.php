<?php

namespace App\Exports;

use App\Services\Comptabilite\Ecritures;
use App\Services\Comptabilite\PlanComptable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Fichiers d'import des logiciels comptables, produits à partir des écritures :
 *
 * - Sage 100 : FEC (fichier des écritures comptables, 18 colonnes séparées par une
 *   tabulation), importé dans Sage 100 avec le modèle d'import FEC livré par Sage ;
 *   encodage ANSI (Windows-1252) recommandé par Sage.
 * - Ciel Compta : XIMPORT.TXT, enregistrements à positions fixes de 142 caractères
 *   (format « Ciel 2003 »), ASCII sans accents, fins de ligne CRLF.
 *
 * Montants à trois décimales (dinar). Chaque pièce garde un numéro d'écriture unique.
 *
 * @phpstan-import-type Ecriture from Ecritures
 */
final class FormatsComptables
{
    /** Positions du format Ciel : champ => longueur (142 caractères). */
    public const CIEL = [
        'mouvement' => 5, 'journal' => 2, 'date' => 8, 'echeance' => 8, 'piece' => 12, 'compte' => 11,
        'libelle' => 25, 'montant' => 13, 'sens' => 1, 'pointage' => 12, 'analytique' => 6, 'intitule' => 34, 'fin' => 5,
    ];

    public const FEC_COLONNES = [
        'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum', 'CompteLib', 'CompAuxNum', 'CompAuxLib',
        'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit', 'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise',
    ];

    public function __construct(private readonly PlanComptable $plan) {}

    /**
     * @param  Collection<int, Ecriture>  $ecritures
     */
    public function sage(Collection $ecritures): string
    {
        $r = $this->plan->reglages();
        $journaux = array_flip($r['journaux']);
        $collectif = $r['collectif_clients'];
        $montant = fn (int $m) => number_format($m / 1000, 3, ',', '');
        $lignes = [implode("\t", self::FEC_COLONNES)];

        foreach ($this->numerotees($ecritures) as [$num, $e]) {
            $client = str_starts_with($e['compte'], (string) config('citywork.compte_client_prefixe'));
            $compte = $client && $collectif !== '' ? $collectif : $e['compte'];
            $lignes[] = implode("\t", array_map(fn ($v) => $this->nettoyer((string) $v), [
                $e['journal'],
                isset($journaux[$e['journal']]) ? __('comptabilite.journals.'.$journaux[$e['journal']]) : $e['journal'],
                $num,
                $e['date']->format('Ymd'),
                $compte,
                $client && $collectif !== '' ? __('comptabilite.client_collectif') : $this->plan->intitule($e['compte'], $e['tiers']),
                $client && $collectif !== '' ? $e['compte'] : '',
                $client && $collectif !== '' ? (string) $e['tiers'] : '',
                $e['piece'],
                $e['date']->format('Ymd'),
                $e['libelle'],
                $montant($e['debit']),
                $montant($e['credit']),
                '', '',
                $e['date']->format('Ymd'),
                '', '',
            ]));
        }

        return $this->ansi(implode("\r\n", $lignes)."\r\n");
    }

    /**
     * @param  Collection<int, Ecriture>  $ecritures
     */
    public function ciel(Collection $ecritures): string
    {
        $lignes = [];
        foreach ($this->numerotees($ecritures) as [$num, $e]) {
            $sens = $e['debit'] > 0 ? 'D' : 'C';
            $valeurs = [
                'mouvement' => (string) $num,
                'journal' => $e['journal'],
                'date' => $e['date']->format('Ymd'),
                'echeance' => ($e['echeance'] ?? $e['date'])->format('Ymd'),
                'piece' => $e['piece'],
                'compte' => $e['compte'],
                'libelle' => $this->libelleCourt($e),
                'montant' => number_format(max($e['debit'], $e['credit']) / 1000, 3, '.', ''),
                'sens' => $sens,
                'pointage' => '',
                'analytique' => '',
                'intitule' => $this->plan->intitule($e['compte'], $e['tiers']),
                'fin' => 'O2003',
            ];
            $ligne = '';
            foreach (self::CIEL as $champ => $longueur) {
                $v = Str::ascii($this->nettoyer($valeurs[$champ]));
                $v = mb_substr($v, 0, $longueur);
                $ligne .= $champ === 'montant' || $champ === 'mouvement'
                    ? str_pad($v, $longueur, ' ', STR_PAD_LEFT)
                    : str_pad($v, $longueur);
            }
            $lignes[] = $ligne;
        }

        return implode("\r\n", $lignes).($lignes ? "\r\n" : '');
    }

    /**
     * Numéro d'écriture par pièce (journal, pièce et date), dans l'ordre des écritures.
     *
     * @param  Collection<int, Ecriture>  $ecritures
     * @return list<array{0: int, 1: Ecriture}>
     */
    private function numerotees(Collection $ecritures): array
    {
        $numeros = [];
        $sortie = [];
        foreach ($ecritures as $e) {
            $cle = $e['journal'].'|'.$e['piece'].'|'.$e['date']->toDateString();
            $numeros[$cle] ??= count($numeros) + 1;
            $sortie[] = [$numeros[$cle], $e];
        }

        return $sortie;
    }

    /**
     * Libellé Ciel (25 caractères) : type abrégé puis client ; le numéro est déjà dans la pièce.
     *
     * @param  Ecriture  $e
     */
    private function libelleCourt(array $e): string
    {
        if ($e['tiers'] === null || $e['tiers'] === '') {
            return $e['libelle'];
        }
        $cle = 'comptabilite.short.'.Str::lower(Str::ascii(Str::before($e['libelle'], ' ')));

        return Lang::has($cle) ? __($cle).' '.$e['tiers'] : $e['tiers'];
    }

    private function nettoyer(string $texte): string
    {
        return trim((string) preg_replace('/[\t\r\n]+/', ' ', str_replace(['–', '—', '’'], ['-', '-', "'"], $texte)));
    }

    private function ansi(string $texte): string
    {
        return (string) iconv('UTF-8', 'Windows-1252//TRANSLIT', $texte);
    }
}
