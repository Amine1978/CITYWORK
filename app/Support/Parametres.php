<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Paramètres réglables depuis la page Paramètres : chaque valeur enregistrée dans
 * `centre.parametres` remplace la clé correspondante de config/citywork.php, pour toute
 * l'application (requêtes, tâches planifiées, files d'attente). Sans valeur enregistrée,
 * la configuration par défaut s'applique.
 */
final class Parametres
{
    /**
     * Clé du paramètre => clé de configuration (sous « citywork. »).
     */
    public const CLES = [
        'tva' => 'tva_basis_points',
        'timbre' => 'timbre_millimes',
        'echeance_jours' => 'echeance_jours',
        'devis_validite_jours' => 'devis_validite_jours',
        'compte_client_prefixe' => 'compte_client_prefixe',
        'alerte_renouvellement_jours' => 'alerte_renouvellement_jours',
        'preavis_mois' => 'preavis_mois',
        'dossier_alerte_jours' => 'dossier.alerte_jours',
        'paiement_actif' => 'paiement.actif',
        'paiement_lien_emails' => 'paiement.lien_emails',
        'paiement_validite_jours' => 'paiement.validite_lien_jours',
        'dossier_relance_automatique' => 'dossier.relance_automatique',
        'dossier_relance_jours' => 'dossier.relance_jours',
        'ville' => 'ville',
        'signature_lien_jours' => 'signature.lien_jours',
        'signature_code_minutes' => 'signature.code_minutes',
        'signature_code_tentatives' => 'signature.code_tentatives',
        'flex_places' => 'flex.places',
        'flex_rappel_jours' => 'flex.rappel_jours',
        'salles_matin' => 'salles.horaires.matin',
        'salles_apres_midi' => 'salles.horaires.apres_midi',
        'salles_horizon_jours' => 'salles.horizon_jours',
        'salles_periode_max_jours' => 'salles.periode_max_jours',
        'avis_heure' => 'avis.heure',
        'relances_automatique' => 'relances.automatique',
        'relances_intervalle_jours' => 'relances.intervalle_jours',
        'relances_heure' => 'relances.heure',
        'rapport_direction_actif' => 'direction.rapport_actif',
        'rapport_direction_heure' => 'direction.heure',
        'rapport_direction_destinataires' => 'direction.destinataires',
    ];

    /**
     * Valeurs par défaut (config/citywork.php), lues avant toute surcharge.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $defauts = null;

    /**
     * Applique les paramètres enregistrés à la configuration. Silencieux si la base ou la
     * colonne n'existe pas encore (installation, migrations, tests).
     *
     * @param  array<string, mixed>|null  $valeurs  valeurs à appliquer (sinon lues en base)
     */
    public static function appliquer(?array $valeurs = null): void
    {
        self::defauts();
        if ($valeurs === null) {
            try {
                $brut = DB::table('centre')->orderBy('id')->value('parametres');
            } catch (Throwable) {
                return;
            }
            $valeurs = is_string($brut) ? (json_decode($brut, true) ?: []) : [];
        }

        $config = [];
        foreach (self::CLES as $cle => $chemin) {
            $config['citywork.'.$chemin] = array_key_exists($cle, $valeurs) && $valeurs[$cle] !== null
                ? $valeurs[$cle]
                : self::$defauts[$cle];
        }
        config($config);
    }

    /**
     * Valeurs par défaut de chaque paramètre (config/citywork.php).
     *
     * @return array<string, mixed>
     */
    public static function defauts(): array
    {
        if (self::$defauts === null) {
            self::$defauts = [];
            foreach (self::CLES as $cle => $chemin) {
                self::$defauts[$cle] = config('citywork.'.$chemin);
            }
        }

        return self::$defauts;
    }

    /**
     * Valeur effective d'un paramètre.
     */
    public static function valeur(string $cle): mixed
    {
        return config('citywork.'.self::CLES[$cle]);
    }

    /** Oublie les valeurs par défaut mémorisées (tests qui changent la configuration). */
    public static function oublier(): void
    {
        self::$defauts = null;
    }
}
