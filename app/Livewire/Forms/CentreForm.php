<?php

namespace App\Livewire\Forms;

use App\Models\Centre;
use App\Support\RetenueSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Formulaire de la fiche du centre (joue le rôle de Form Request pour Livewire).
 */
class CentreForm extends Form
{
    public string $nom = '';

    public string $representant_legal = '';

    public string $matricule_fiscal = '';

    public string $adresse = '';

    public string $telephone = '';

    public string $email = '';

    public string $horaires = '';

    public string $modele_facture = 'classique';

    /** Mémoire de règlement avant la facture. */
    public bool $facturation_memoire = true;

    public int|string $cheque_retard_jours = 10;

    /** Avis d'échéance : envoi automatique et délai avant le mois. */
    public bool $avis_automatique = true;

    public int|string $avis_jours_avant = 10;

    /** Annulation des réservations : préavis et taux des frais au-delà. */
    public int|string $annulation_salle_heures = 24;

    public int|string $annulation_salle_taux = 50;

    public int|string $annulation_bureau_jours = 7;

    public int|string $annulation_bureau_taux = 100;

    /** Retenue à la source : taux proposés en %, séparés par « ; » (ex. « 1,5 ; 3 ; 10 »). */
    public string $retenues_ttc = '';

    public string $retenues_tva = '';

    /** @var list<array{cle: string, valeur: string}> */
    public array $infos = [];

    /** @var list<array{id: int|null, nom: string, adresse: string, telephone: string, email: string}> */
    public array $filiales = [];

    public function fill(mixed $values): void
    {
        if ($values instanceof Centre) {
            $centre = $values;
            parent::fill([
                'nom' => $centre->nom,
                'representant_legal' => (string) $centre->representant_legal,
                'matricule_fiscal' => (string) $centre->matricule_fiscal,
                'adresse' => (string) $centre->adresse,
                'telephone' => (string) $centre->telephone,
                'email' => (string) $centre->email,
                'horaires' => (string) $centre->horaires,
                'modele_facture' => $centre->modele_facture,
                'facturation_memoire' => $centre->facturationParMemoire(),
                'cheque_retard_jours' => $centre->cheque_retard_jours,
                'avis_automatique' => $centre->avisAutomatique(),
                'avis_jours_avant' => $centre->avisJoursAvant(),
                'annulation_salle_heures' => $centre->reglesAnnulation()['salle_heures'],
                'annulation_salle_taux' => $centre->reglesAnnulation()['salle_taux'],
                'annulation_bureau_jours' => $centre->reglesAnnulation()['bureau_jours'],
                'annulation_bureau_taux' => $centre->reglesAnnulation()['bureau_taux'],
                'retenues_ttc' => self::tauxEnTexte($centre->tauxRetenues()['ttc']),
                'retenues_tva' => self::tauxEnTexte($centre->tauxRetenues()['tva']),
                'infos' => $centre->infos ?? [],
                'filiales' => $centre->filiales->map(fn ($f) => [
                    'id' => $f->id,
                    'nom' => $f->nom,
                    'adresse' => (string) $f->adresse,
                    'telephone' => (string) $f->telephone,
                    'email' => (string) $f->email,
                ])->values()->all(),
            ]);

            return;
        }

        parent::fill($values);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:120'],
            'representant_legal' => ['nullable', 'string', 'max:120'],
            'matricule_fiscal' => ['nullable', 'string', 'max:40'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\s-]*$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'horaires' => ['nullable', 'string', 'max:160'],
            'modele_facture' => ['required', Rule::in(config('citywork.modeles_facture'))],
            'facturation_memoire' => ['boolean'],
            'cheque_retard_jours' => ['required', 'integer', 'min:1', 'max:90'],
            'avis_automatique' => ['boolean'],
            'avis_jours_avant' => ['required', 'integer', 'min:1', 'max:28'],
            'annulation_salle_heures' => ['required', 'integer', 'min:0', 'max:720'],
            'annulation_salle_taux' => ['required', 'integer', 'min:0', 'max:100'],
            'annulation_bureau_jours' => ['required', 'integer', 'min:0', 'max:365'],
            'annulation_bureau_taux' => ['required', 'integer', 'min:0', 'max:100'],
            'retenues_ttc' => ['nullable', 'string', 'max:120', self::regleTaux()],
            'retenues_tva' => ['nullable', 'string', 'max:120', self::regleTaux()],
            'infos' => ['array', 'max:30'],
            'infos.*.cle' => ['required_with:infos.*.valeur', 'nullable', 'string', 'max:60'],
            'infos.*.valeur' => ['required_with:infos.*.cle', 'nullable', 'string', 'max:255'],
            'filiales' => ['array', 'max:30'],
            'filiales.*.nom' => ['required', 'string', 'max:120'],
            'filiales.*.adresse' => ['nullable', 'string', 'max:255'],
            'filiales.*.telephone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\s-]*$/'],
            'filiales.*.email' => ['nullable', 'email', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'nom' => 'nom du centre',
            'infos.*.cle' => 'intitulé',
            'infos.*.valeur' => 'information',
            'filiales.*.nom' => 'nom de la filiale',
            'filiales.*.telephone' => 'téléphone de la filiale',
            'filiales.*.email' => 'e-mail de la filiale',
        ];
    }

    /**
     * Retire les lignes vides des informations libres.
     *
     * @param  array<int, array<string, string|null>>  $rows
     * @return list<array{cle: string, valeur: string}>
     */
    private static function cleanInfos(array $rows): array
    {
        $clean = [];
        foreach ($rows as $row) {
            $cle = trim((string) ($row['cle'] ?? ''));
            $valeur = trim((string) ($row['valeur'] ?? ''));
            if ($cle !== '' || $valeur !== '') {
                $clean[] = ['cle' => $cle, 'valeur' => $valeur];
            }
        }

        return $clean;
    }

    public function save(Centre $centre): void
    {
        $data = $this->validate();
        $blank = fn (?string $v) => filled($v) ? trim($v) : null;

        DB::transaction(function () use ($centre, $data, $blank) {
            $centre->update([
                'nom' => trim($data['nom']),
                'representant_legal' => $blank($data['representant_legal']),
                'matricule_fiscal' => $blank($data['matricule_fiscal']),
                'adresse' => $blank($data['adresse']),
                'telephone' => $blank($data['telephone']),
                'email' => $blank($data['email']),
                'horaires' => $blank($data['horaires']),
                'modele_facture' => $data['modele_facture'],
                'facturation_memoire' => (bool) $data['facturation_memoire'],
                'cheque_retard_jours' => (int) $data['cheque_retard_jours'],
                'avis_automatique' => (bool) $data['avis_automatique'],
                'avis_jours_avant' => (int) $data['avis_jours_avant'],
                'annulation' => [
                    'salle_heures' => (int) $data['annulation_salle_heures'],
                    'salle_taux' => (int) $data['annulation_salle_taux'],
                    'bureau_jours' => (int) $data['annulation_bureau_jours'],
                    'bureau_taux' => (int) $data['annulation_bureau_taux'],
                ],
                'retenues' => [
                    'ttc' => self::tauxDepuisTexte((string) $data['retenues_ttc']),
                    'tva' => self::tauxDepuisTexte((string) $data['retenues_tva']),
                ],
                'infos' => self::cleanInfos($data['infos'] ?? []),
            ]);

            $keep = [];
            foreach (array_values($data['filiales']) as $position => $f) {
                $attributes = [
                    'nom' => trim($f['nom']),
                    'adresse' => $blank($f['adresse'] ?? null),
                    'telephone' => $blank($f['telephone'] ?? null),
                    'email' => $blank($f['email'] ?? null),
                    'position' => $position,
                ];
                $id = $this->filiales[$position]['id'] ?? null;
                $filiale = $id ? $centre->filiales()->whereKey($id)->first() : null;
                $filiale ? $filiale->update($attributes) : $filiale = $centre->filiales()->create($attributes);
                $keep[] = $filiale->id;
            }
            $centre->filiales()->whereNotIn('id', $keep)->delete();
        });
    }

    /**
     * @param  list<int>  $taux  centièmes de %
     */
    private static function tauxEnTexte(array $taux): string
    {
        return implode(' ; ', array_map(fn (int $t) => rtrim(rtrim(number_format($t / 100, 2, ',', ''), '0'), ','), $taux));
    }

    /**
     * @return list<int> centièmes de %, triés, sans doublon
     */
    private static function tauxDepuisTexte(string $texte): array
    {
        $taux = [];
        foreach (preg_split('/\s*;\s*/', trim($texte), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $morceau) {
            $t = RetenueSource::parseTaux($morceau);
            if ($t !== null) {
                $taux[] = $t;
            }
        }
        $taux = array_values(array_unique($taux));
        sort($taux);

        return $taux;
    }

    private static function regleTaux(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            foreach (preg_split('/\s*;\s*/', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $morceau) {
                if (RetenueSource::parseTaux($morceau) === null) {
                    $fail(__('centre.errors.taux_retenue', ['valeur' => $morceau]));

                    return;
                }
            }
        };
    }
}
