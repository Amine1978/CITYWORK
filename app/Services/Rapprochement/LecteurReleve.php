<?php

namespace App\Services\Rapprochement;

use App\Exceptions\ReleveIllisible;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Lit un relevé bancaire.
 *
 * Fichier (.xlsx, .xls, .csv) : une feuille avec les colonnes Date opération, Libellé opération,
 * Réf. valeur, COMPTE, Débit, Crédit ; la ligne d'en-tête est cherchée dans les premières lignes
 * (un titre peut la précéder) ; les dates peuvent être des dates Excel ou du texte jj/mm/aaaa.
 * Crédits : seuls ceux d'un COMPTE commençant par le préfixe client (411) sont retenus.
 * Débits : lus à part, tous comptes confondus, pour les dépenses.
 *
 * Collage : une ligne par opération, « date;libellé;montant » (référence et compte facultatifs
 * en 4e et 5e champs) ; un montant négatif est un débit.
 */
final class LecteurReleve
{
    /** Colonnes reconnues, par mot-clé de l'en-tête normalisé. */
    private const COLONNES = [
        'date' => ['DATEOPERATION', 'DATEOPE', 'DATE'],
        'libelle' => ['LIBELLEOPERATION', 'LIBELLE'],
        'reference' => ['REFVALEUR', 'REFERENCE', 'REF'],
        'compte' => ['COMPTE'],
        'debit' => ['DEBIT'],
        'credit' => ['CREDIT'],
    ];

    public function lireFichier(string $chemin, string $extension): LectureReleve
    {
        $extension = strtolower($extension);
        if (! in_array($extension, ['xlsx', 'xls', 'csv', 'txt'], true)) {
            throw new ReleveIllisible(__('rapprochement.errors.format'));
        }

        try {
            $reader = IOFactory::createReader(match ($extension) {
                'xlsx' => 'Xlsx',
                'xls' => 'Xls',
                default => 'Csv',
            });
            if ($reader instanceof Csv) {
                $reader->setInputEncoding(Csv::GUESS_ENCODING);
                $reader->setDelimiter($this->separateur($chemin));
            }
            $reader->setReadDataOnly(true);
            $lignes = $reader->load($chemin)->getSheet(0)->toArray(null, false, false, false);
        } catch (Throwable $e) {
            throw new ReleveIllisible(__('rapprochement.errors.unreadable'), previous: $e);
        }

        return $this->analyser($lignes);
    }

    /**
     * @param  list<list<mixed>>  $lignes
     */
    public function analyser(array $lignes): LectureReleve
    {
        [$entete, $colonnes] = $this->entete($lignes);
        $prefixe = (string) config('citywork.compte_client_prefixe');

        $retenues = $sorties = [];
        $lues = $debits = $autres = 0;
        foreach ($lignes as $i => $ligne) {
            if ($i <= $entete) {
                continue;
            }
            $date = $ligne[$colonnes['date']] ?? null;
            $credit = $this->montant($ligne[$colonnes['credit']] ?? null, $i);
            $debit = $this->montant($ligne[$colonnes['debit']] ?? null, $i);
            $compte = $this->texte($ligne[$colonnes['compte']] ?? null);
            if ($credit === null && $debit === null) {
                continue; // ligne vide ou intertitre
            }
            if ($compte === null && ! $this->estDate($date)) {
                continue; // solde, report ou sous-total : ni date ni compte
            }
            $lues++;

            if ($credit === null || ! $credit->isPositive()) {
                $debits++;
                $sortie = self::absolu($debit ?? $credit);
                if ($sortie !== null && $this->estDate($date)) {
                    $sorties[] = new LigneBrute(
                        position: $i + 1,
                        date: $this->date($date, $i),
                        libelle: Str::limit($this->texte($ligne[$colonnes['libelle']] ?? null) ?? '', 250, ''),
                        reference: $this->texte($ligne[$colonnes['reference']] ?? null),
                        compte: $compte,
                        montant: $sortie,
                    );
                }

                continue;
            }
            if (! str_starts_with((string) $compte, $prefixe)) {
                $autres++;

                continue;
            }

            $retenues[] = new LigneBrute(
                position: $i + 1,
                date: $this->date($date, $i),
                libelle: Str::limit($this->texte($ligne[$colonnes['libelle']] ?? null) ?? '', 250, ''),
                reference: $this->texte($ligne[$colonnes['reference']] ?? null),
                compte: $compte,
                montant: $credit,
            );
        }

        return new LectureReleve($retenues, $lues, $debits, $autres, $sorties);
    }

    public function lireCollage(string $texte): LectureReleve
    {
        $retenues = $sorties = [];
        $lues = $debits = 0;
        foreach (preg_split('/\R/', trim($texte)) ?: [] as $i => $brute) {
            if (trim($brute) === '') {
                continue;
            }
            $champs = array_map('trim', explode(';', $brute));
            if (count($champs) < 3) {
                throw new ReleveIllisible(__('rapprochement.errors.paste_line', ['ligne' => $i + 1]));
            }
            $lues++;
            $montant = $this->montant($champs[2], $i);
            $debit = $montant === null || ! $montant->isPositive();
            $debits += (int) $debit;
            $valeur = $debit ? self::absolu($montant) : $montant;
            if ($valeur === null) {
                continue;
            }

            $brute = new LigneBrute(
                position: $i + 1,
                date: $this->date($champs[0], $i),
                libelle: Str::limit($champs[1], 250, ''),
                reference: ($champs[3] ?? '') !== '' ? $champs[3] : null,
                compte: ($champs[4] ?? '') !== '' ? $champs[4] : null,
                montant: $valeur,
            );
            if ($debit) {
                $sorties[] = $brute;
            } else {
                $retenues[] = $brute;
            }
        }

        if ($lues === 0) {
            throw new ReleveIllisible(__('rapprochement.errors.empty'));
        }

        return new LectureReleve($retenues, $lues, $debits, 0, $sorties);
    }

    /** Montant d'un débit, écrit avec ou sans signe ; null s'il est nul. */
    private static function absolu(?Money $montant): ?Money
    {
        return $montant === null || $montant->isZero() ? null : Money::ofMillimes(abs($montant->millimes));
    }

    /**
     * Repère la ligne d'en-tête parmi les 15 premières et l'index de chaque colonne.
     *
     * @param  list<list<mixed>>  $lignes
     * @return array{0: int, 1: array<string, int>}
     */
    private function entete(array $lignes): array
    {
        foreach (array_slice($lignes, 0, 15, true) as $i => $ligne) {
            $normalisees = array_map(fn ($v) => $this->normaliser((string) $v), $ligne);
            $trouvees = [];
            foreach (self::COLONNES as $cle => $motsCles) {
                foreach ($motsCles as $mot) {
                    $index = array_search($mot, $normalisees, true);
                    if ($index === false) {
                        foreach ($normalisees as $j => $n) {
                            if ($n !== '' && str_starts_with($n, $mot) && ! in_array($j, $trouvees, true)) {
                                $index = $j;
                                break;
                            }
                        }
                    }
                    if ($index !== false && ! in_array($index, $trouvees, true)) {
                        $trouvees[$cle] = (int) $index;
                        break;
                    }
                }
            }
            if (count($trouvees) === count(self::COLONNES)) {
                return [(int) $i, $trouvees];
            }
        }

        throw new ReleveIllisible(__('rapprochement.errors.columns'));
    }

    private function normaliser(string $texte): string
    {
        return (string) preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii($texte)));
    }

    private function vide(mixed $valeur): bool
    {
        return $valeur === null || (is_string($valeur) && trim($valeur) === '');
    }

    private function texte(mixed $valeur): ?string
    {
        if ($this->vide($valeur)) {
            return null;
        }
        if (is_float($valeur) && floor($valeur) === $valeur) {
            $valeur = (int) $valeur; // compte ou référence lus comme nombres
        }

        return trim((string) $valeur);
    }

    private function montant(mixed $valeur, int $i): ?Money
    {
        if ($this->vide($valeur)) {
            return null;
        }
        if (is_int($valeur) || is_float($valeur)) {
            // Valeur numérique d'Excel : arrondie au millime, puis entier.
            return Money::ofMillimes((int) round($valeur * 1000));
        }
        $montant = Money::tryParse(str_replace("'", '', (string) $valeur));
        if ($montant === null) {
            throw new ReleveIllisible(__('rapprochement.errors.amount', ['ligne' => $i + 1, 'valeur' => (string) $valeur]));
        }

        return $montant;
    }

    private function estDate(mixed $valeur): bool
    {
        try {
            $this->date($valeur, 0);

            return true;
        } catch (ReleveIllisible) {
            return false;
        }
    }

    private function date(mixed $valeur, int $i): CarbonImmutable
    {
        if ((is_int($valeur) || is_float($valeur)) && $valeur > 0 && $valeur < 2958466) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject($valeur))->startOfDay();
        }
        $texte = trim((string) $valeur);
        foreach (['!d/m/Y', '!d/m/y', '!Y-m-d', '!d-m-Y', '!d.m.Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $texte);
            } catch (Throwable) {
                $date = null;
            }
            if ($date instanceof CarbonImmutable && $date->format(ltrim($format, '!')) === $texte) {
                return $date;
            }
        }

        throw new ReleveIllisible(__('rapprochement.errors.date', ['ligne' => $i + 1, 'valeur' => $texte]));
    }

    private function separateur(string $chemin): string
    {
        $debut = (string) file_get_contents($chemin, length: 4096);

        return substr_count($debut, ';') >= substr_count($debut, ',') ? ';' : ',';
    }
}
