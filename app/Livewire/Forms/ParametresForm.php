<?php

namespace App\Livewire\Forms;

use App\Models\Centre;
use App\Rules\MoneyAmount;
use App\Support\Money;
use App\Support\Parametres;
use Closure;
use Livewire\Form;

/**
 * Paramètres généraux (page Paramètres) : facturation, contrats, salles, relances.
 * Enregistrés dans `centre.parametres` ; ils remplacent les valeurs de config/citywork.php.
 */
class ParametresForm extends Form
{
    // Facturation
    public string $tva = '19';

    public string $timbre = '1,000';

    public int|string $echeance_jours = 15;

    public int|string $devis_validite_jours = 30;

    public string $compte_client_prefixe = '411';

    // Contrats et signature
    public int|string $alerte_renouvellement_jours = 30;

    public int|string $preavis_mois = 1;

    public string $ville = 'Tunis';

    // Dossier de domiciliation
    public int|string $dossier_alerte_jours = 30;

    public bool $paiement_actif = false;

    public bool $paiement_lien_emails = true;

    public int|string $paiement_validite_jours = 30;

    public bool $dossier_relance_automatique = false;

    public int|string $dossier_relance_jours = 15;

    public int|string $signature_lien_jours = 14;

    public int|string $signature_code_minutes = 10;

    public int|string $signature_code_tentatives = 5;

    // Salles de réunion
    public string $matin_debut = '08:00';

    public string $matin_fin = '13:00';

    public string $apres_midi_debut = '14:00';

    public string $apres_midi_fin = '19:00';

    public int|string $salles_horizon_jours = 90;

    public int|string $salles_periode_max_jours = 31;

    // Coworking flex
    public int|string $flex_places = 20;

    public int|string $flex_rappel_jours = 15;

    // Relances et avis
    public string $avis_heure = '07:00';

    public bool $relances_automatique = false;

    public int|string $relances_intervalle_jours = 7;

    public string $relances_heure = '08:00';

    // Rapport de direction
    public bool $rapport_direction_actif = false;

    public string $rapport_direction_heure = '08:00';

    /** Une adresse par ligne (virgules et points-virgules acceptés). */
    public string $rapport_direction_destinataires = '';

    /**
     * Valeurs effectives (enregistrées ou par défaut).
     */
    public function charger(): void
    {
        $v = fn (string $cle) => Parametres::valeur($cle);
        $matin = (array) $v('salles_matin');
        $am = (array) $v('salles_apres_midi');
        $tva = (int) $v('tva');

        parent::fill([
            'tva' => rtrim(rtrim(number_format($tva / 100, 2, ',', ''), '0'), ','),
            'timbre' => Money::ofMillimes((int) $v('timbre'))->toInput(),
            'echeance_jours' => (int) $v('echeance_jours'),
            'devis_validite_jours' => (int) $v('devis_validite_jours'),
            'compte_client_prefixe' => (string) $v('compte_client_prefixe'),
            'alerte_renouvellement_jours' => (int) $v('alerte_renouvellement_jours'),
            'preavis_mois' => (int) $v('preavis_mois'),
            'ville' => (string) $v('ville'),
            'dossier_alerte_jours' => (int) $v('dossier_alerte_jours'),
            'paiement_actif' => (bool) $v('paiement_actif'),
            'paiement_lien_emails' => (bool) $v('paiement_lien_emails'),
            'paiement_validite_jours' => (int) $v('paiement_validite_jours'),
            'dossier_relance_automatique' => (bool) $v('dossier_relance_automatique'),
            'dossier_relance_jours' => (int) $v('dossier_relance_jours'),
            'signature_lien_jours' => (int) $v('signature_lien_jours'),
            'signature_code_minutes' => (int) $v('signature_code_minutes'),
            'signature_code_tentatives' => (int) $v('signature_code_tentatives'),
            'matin_debut' => (string) ($matin[0] ?? '08:00'),
            'matin_fin' => (string) ($matin[1] ?? '13:00'),
            'apres_midi_debut' => (string) ($am[0] ?? '14:00'),
            'apres_midi_fin' => (string) ($am[1] ?? '19:00'),
            'salles_horizon_jours' => (int) $v('salles_horizon_jours'),
            'salles_periode_max_jours' => (int) $v('salles_periode_max_jours'),
            'flex_places' => (int) $v('flex_places'),
            'flex_rappel_jours' => (int) $v('flex_rappel_jours'),
            'avis_heure' => (string) $v('avis_heure'),
            'relances_automatique' => (bool) $v('relances_automatique'),
            'relances_intervalle_jours' => (int) $v('relances_intervalle_jours'),
            'relances_heure' => (string) $v('relances_heure'),
            'rapport_direction_actif' => (bool) $v('rapport_direction_actif'),
            'rapport_direction_heure' => (string) $v('rapport_direction_heure'),
            'rapport_direction_destinataires' => implode("\n", (array) $v('rapport_direction_destinataires')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $heure = ['required', 'date_format:H:i'];

        return [
            'tva' => ['required', 'regex:/^\d{1,2}([.,]\d{1,2})?$/'],
            'timbre' => ['required', new MoneyAmount(0, 100_000)],
            'echeance_jours' => ['required', 'integer', 'min:0', 'max:120'],
            'devis_validite_jours' => ['required', 'integer', 'min:1', 'max:365'],
            'compte_client_prefixe' => ['required', 'regex:/^\d{2,6}$/'],
            'alerte_renouvellement_jours' => ['required', 'integer', 'min:1', 'max:365'],
            'preavis_mois' => ['required', 'integer', 'min:0', 'max:12'],
            'ville' => ['required', 'string', 'max:60'],
            'dossier_alerte_jours' => ['required', 'integer', 'min:1', 'max:180'],
            'paiement_actif' => ['boolean'],
            'paiement_lien_emails' => ['boolean'],
            'paiement_validite_jours' => ['required', 'integer', 'min:1', 'max:90'],
            'dossier_relance_automatique' => ['boolean'],
            'dossier_relance_jours' => ['required', 'integer', 'min:1', 'max:90'],
            'signature_lien_jours' => ['required', 'integer', 'min:1', 'max:90'],
            'signature_code_minutes' => ['required', 'integer', 'min:2', 'max:60'],
            'signature_code_tentatives' => ['required', 'integer', 'min:1', 'max:10'],
            'matin_debut' => $heure,
            'matin_fin' => [...$heure, 'after:matin_debut'],
            'apres_midi_debut' => [...$heure, 'after_or_equal:matin_fin'],
            'apres_midi_fin' => [...$heure, 'after:apres_midi_debut'],
            'salles_horizon_jours' => ['required', 'integer', 'min:7', 'max:730'],
            'salles_periode_max_jours' => ['required', 'integer', 'min:1', 'max:366'],
            'flex_places' => ['required', 'integer', 'min:0', 'max:1000'],
            'flex_rappel_jours' => ['required', 'integer', 'min:1', 'max:90'],
            'avis_heure' => $heure,
            'relances_automatique' => ['boolean'],
            'relances_intervalle_jours' => ['required', 'integer', 'min:1', 'max:60'],
            'relances_heure' => $heure,
            'rapport_direction_actif' => ['boolean'],
            'rapport_direction_heure' => $heure,
            'rapport_direction_destinataires' => ['nullable', 'required_if_accepted:rapport_direction_actif', 'string', 'max:2000',
                function (string $attribut, mixed $valeur, Closure $echec): void {
                    $adresses = $this->adresses((string) $valeur);
                    if (count($adresses) > 10) {
                        $echec(__('parametres.errors.destinataires_max'));
                    }
                    foreach ($adresses as $a) {
                        if (filter_var($a, FILTER_VALIDATE_EMAIL) === false) {
                            $echec(__('parametres.errors.destinataire', ['adresse' => $a]));
                        }
                    }
                }],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return collect(__('parametres.fields'))->mapWithKeys(fn ($l, $k) => [$k => $l])->all();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'matin_fin.after' => __('parametres.errors.matin'),
            'apres_midi_debut.after_or_equal' => __('parametres.errors.pause'),
            'apres_midi_fin.after' => __('parametres.errors.apres_midi'),
            'rapport_direction_destinataires.required_if_accepted' => __('parametres.errors.destinataires'),
            'tva.regex' => __('parametres.errors.tva'),
            'compte_client_prefixe.regex' => __('parametres.errors.prefixe'),
        ];
    }

    /**
     * Valeurs à enregistrer, au format de la configuration.
     *
     * @return array<string, mixed>
     */
    public function valeurs(): array
    {
        $tva = str_replace(',', '.', $this->tva);
        [$e, $d] = array_pad(explode('.', $tva), 2, '');

        return [
            'tva' => (int) $e * 100 + (int) str_pad($d, 2, '0'),
            'timbre' => Money::parse($this->timbre)->millimes,
            'echeance_jours' => (int) $this->echeance_jours,
            'devis_validite_jours' => (int) $this->devis_validite_jours,
            'compte_client_prefixe' => $this->compte_client_prefixe,
            'alerte_renouvellement_jours' => (int) $this->alerte_renouvellement_jours,
            'preavis_mois' => (int) $this->preavis_mois,
            'ville' => trim($this->ville),
            'dossier_alerte_jours' => (int) $this->dossier_alerte_jours,
            'paiement_actif' => $this->paiement_actif,
            'paiement_lien_emails' => $this->paiement_lien_emails,
            'paiement_validite_jours' => (int) $this->paiement_validite_jours,
            'dossier_relance_automatique' => $this->dossier_relance_automatique,
            'dossier_relance_jours' => (int) $this->dossier_relance_jours,
            'signature_lien_jours' => (int) $this->signature_lien_jours,
            'signature_code_minutes' => (int) $this->signature_code_minutes,
            'signature_code_tentatives' => (int) $this->signature_code_tentatives,
            'salles_matin' => [$this->matin_debut, $this->matin_fin],
            'salles_apres_midi' => [$this->apres_midi_debut, $this->apres_midi_fin],
            'salles_horizon_jours' => (int) $this->salles_horizon_jours,
            'salles_periode_max_jours' => (int) $this->salles_periode_max_jours,
            'flex_places' => (int) $this->flex_places,
            'flex_rappel_jours' => (int) $this->flex_rappel_jours,
            'avis_heure' => $this->avis_heure,
            'relances_automatique' => $this->relances_automatique,
            'relances_intervalle_jours' => (int) $this->relances_intervalle_jours,
            'relances_heure' => $this->relances_heure,
            'rapport_direction_actif' => $this->rapport_direction_actif,
            'rapport_direction_heure' => $this->rapport_direction_heure,
            'rapport_direction_destinataires' => $this->adresses($this->rapport_direction_destinataires),
        ];
    }

    /**
     * @return list<string>
     */
    private function adresses(string $texte): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $a) => mb_strtolower(trim($a)), preg_split('/[\s,;]+/', $texte) ?: [],
        ))));
    }

    public function save(Centre $centre): void
    {
        $this->validate();
        $valeurs = $this->valeurs();
        $centre->update(['parametres' => $valeurs]);
        Parametres::appliquer($valeurs);
    }
}
