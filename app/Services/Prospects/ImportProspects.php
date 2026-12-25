<?php

namespace App\Services\Prospects;

use App\Models\Formule;
use App\Models\Prospect;
use App\Services\Prospects;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Import de prospects depuis un fichier Excel ou CSV (salon, fichier existant) : colonnes
 * reconnues par leur intitulé, doublons (même e-mail ou téléphone) ignorés.
 */
class ImportProspects
{
    /** Intitulés acceptés (sans accents, espaces ni ponctuation, en majuscules). */
    private const COLONNES = [
        'nom' => ['NOM', 'CONTACT', 'NOMCOMPLET', 'NOMPRENOM', 'PRENOMNOM'],
        'societe' => ['SOCIETE', 'ENTREPRISE', 'RAISONSOCIALE', 'COMPANY'],
        'email' => ['EMAIL', 'MAIL', 'COURRIEL', 'ADRESSEEMAIL'],
        'telephone' => ['TELEPHONE', 'TEL', 'MOBILE', 'GSM', 'PORTABLE'],
        'formule' => ['FORMULE', 'OFFRE', 'BESOIN', 'INTERET'],
        'source' => ['SOURCE', 'CANAL', 'ORIGINE'],
        'postes' => ['POSTES', 'NOMBREDEPOSTES', 'PERSONNES'],
        'date' => ['DATESOUHAITEE', 'DATE', 'DEBUT'],
        'budget' => ['BUDGET'],
        'notes' => ['NOTES', 'NOTE', 'COMMENTAIRE', 'COMMENTAIRES', 'REMARQUE'],
    ];

    public function __construct(private readonly Prospects $prospects) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function lire(string $chemin, string $extension): array
    {
        $extension = strtolower($extension);
        if (! in_array($extension, ['xlsx', 'xls', 'csv', 'txt'], true)) {
            throw new DomainException(__('prospects.import.errors.format'));
        }
        try {
            $reader = IOFactory::createReader(match ($extension) {
                'xlsx' => 'Xlsx', 'xls' => 'Xls', default => 'Csv',
            });
            if ($reader instanceof Csv) {
                $reader->setInputEncoding(Csv::GUESS_ENCODING);
                $premiere = (string) fgets(fopen($chemin, 'r') ?: throw new DomainException(__('prospects.import.errors.unreadable')));
                $reader->setDelimiter(substr_count($premiere, ';') >= substr_count($premiere, ',') ? ';' : ',');
            }
            $reader->setReadDataOnly(true);
            $lignes = $reader->load($chemin)->getSheet(0)->toArray(null, false, false, false);
        } catch (DomainException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new DomainException(__('prospects.import.errors.unreadable'), previous: $e);
        }

        return $this->analyser($lignes);
    }

    /**
     * Lignes lues avec leur état : « nouveau », « doublon » ou « invalide ».
     *
     * @param  list<list<mixed>>  $lignes
     * @return list<array<string, mixed>>
     */
    public function analyser(array $lignes): array
    {
        $entete = null;
        $colonnes = [];
        foreach (array_slice($lignes, 0, 10, true) as $i => $ligne) {
            $trouvees = [];
            foreach ($ligne as $j => $cellule) {
                $cle = $this->cle((string) $cellule);
                foreach (self::COLONNES as $champ => $noms) {
                    if (! isset($trouvees[$champ]) && in_array($cle, $noms, true)) {
                        $trouvees[$champ] = $j;
                    }
                }
            }
            if (isset($trouvees['nom']) || isset($trouvees['societe'])) {
                $entete = $i;
                $colonnes = $trouvees;
                break;
            }
        }
        if ($entete === null || (! isset($colonnes['email']) && ! isset($colonnes['telephone']))) {
            throw new DomainException(__('prospects.import.errors.columns'));
        }

        $formules = Formule::query()->get(['id', 'nom']);
        $vus = [];
        $resultat = [];
        foreach ($lignes as $i => $ligne) {
            if ($i <= $entete) {
                continue;
            }
            $val = fn (string $champ) => isset($colonnes[$champ]) ? trim((string) ($ligne[$colonnes[$champ]] ?? '')) : '';
            $nom = $val('nom');
            $societe = $val('societe');
            $email = mb_strtolower($val('email'));
            $tel = $val('telephone');
            if ($nom === '' && $societe === '' && $email === '' && $tel === '') {
                continue;
            }
            $formuleTexte = $val('formule');
            $formule = $formuleTexte === '' ? null : $formules->first(fn (Formule $f) => $this->cle($f->nom) === $this->cle($formuleTexte))
                ?? $formules->first(fn (Formule $f) => str_contains($this->cle($f->nom), $this->cle($formuleTexte)));
            $postes = ctype_digit($val('postes')) ? min(999, (int) $val('postes')) : null;
            $budget = $val('budget') !== '' ? Money::tryParse(str_replace(['TND', 'DT', ' '], '', $val('budget'))) : null;

            $erreur = match (true) {
                $nom === '' && $societe === '' => __('prospects.import.errors.nom'),
                $email === '' && $tel === '' => __('prospects.import.errors.contact'),
                $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false => __('prospects.import.errors.email'),
                default => null,
            };
            $cleDoublon = $email !== '' ? $email : preg_replace('/\D+/', '', $tel);
            $doublon = $erreur === null && (isset($vus[$cleDoublon]) || Prospect::doublon($email ?: null, $tel ?: null) !== null);
            $vus[$cleDoublon] = true;

            $resultat[] = [
                'ligne' => $i + 1,
                'nom' => mb_substr($nom !== '' ? $nom : $societe, 0, 120),
                'societe' => $nom !== '' && $societe !== '' ? mb_substr($societe, 0, 150) : null,
                'email' => $email !== '' ? mb_substr($email, 0, 150) : null,
                'telephone' => $tel !== '' ? mb_substr($tel, 0, 30) : null,
                'formule_id' => $formule?->id,
                'formule' => $formule !== null ? $formule->nom : ($formuleTexte !== '' ? $formuleTexte : null),
                'source' => $this->source($val('source')),
                'postes' => $postes,
                'date_souhaitee' => $this->date($ligne[$colonnes['date'] ?? -1] ?? null),
                'budget' => $budget?->millimes,
                'notes' => $val('notes') !== '' ? mb_substr($val('notes'), 0, 2000) : null,
                'etat' => $erreur !== null ? 'invalide' : ($doublon ? 'doublon' : 'nouveau'),
                'erreur' => $erreur,
            ];
        }

        return $resultat;
    }

    /**
     * Crée les prospects des lignes « nouveau ».
     *
     * @param  list<array<string, mixed>>  $lignes
     */
    public function importer(array $lignes, ?int $conseillerId = null): int
    {
        $n = 0;
        foreach ($lignes as $l) {
            if (($l['etat'] ?? '') !== 'nouveau' || Prospect::doublon($l['email'], $l['telephone']) !== null) {
                continue;
            }
            $source = in_array($l['source'], Prospect::SOURCES, true) ? $l['source'] : 'import';
            $this->prospects->creer([
                'nom' => $l['nom'], 'societe' => $l['societe'], 'email' => $l['email'], 'telephone' => $l['telephone'],
                'formule_id' => $l['formule_id'], 'postes' => $l['postes'], 'date_souhaitee' => $l['date_souhaitee'],
                'budget' => $l['budget'] !== null ? Money::ofMillimes((int) $l['budget']) : null,
                'besoin' => $l['notes'], 'conseiller_id' => $conseillerId,
            ], $source, __('prospects.activites.importe', ['ligne' => $l['ligne']]));
            $n++;
        }

        return $n;
    }

    private function source(string $texte): string
    {
        $cle = $this->cle($texte);
        if ($cle === '') {
            return 'import';
        }
        foreach (Prospect::SOURCES as $s) {
            if ($cle === $this->cle($s) || $cle === $this->cle(__('prospects.sources.'.$s))) {
                return $s;
            }
        }

        return match (true) {
            str_contains($cle, 'FACEBOOK') => 'facebook',
            str_contains($cle, 'INSTA') => 'instagram',
            str_contains($cle, 'LINKEDIN') => 'linkedin',
            str_contains($cle, 'GOOGLE') => 'google',
            str_contains($cle, 'SALON') => 'salon',
            str_contains($cle, 'SITE') || str_contains($cle, 'WEB') => 'site_web',
            str_contains($cle, 'TEL') => 'telephone',
            default => 'import',
        };
    }

    private function date(mixed $valeur): ?string
    {
        try {
            if (is_numeric($valeur) && (float) $valeur > 20000) {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $valeur))->toDateString();
            }
            $t = trim((string) $valeur);
            if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $t, $m)) {
                return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
                return CarbonImmutable::parse($t)->toDateString();
            }
        } catch (Throwable) {
        }

        return null;
    }

    private function cle(string $texte): string
    {
        $t = strtoupper((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte));

        return (string) preg_replace('/[^A-Z0-9]/', '', $t);
    }
}
