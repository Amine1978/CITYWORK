<?php

namespace App\Support;

use App\Models\Centre;
use App\Models\Contrat;
use Carbon\CarbonImmutable;

/**
 * Données des actes liés à un contrat (contrat signé et attestation de domiciliation),
 * pour les modèles Blade resources/views/documents/actes/*.blade.php. Les textes eux-mêmes
 * restent dans ces modèles, modifiables sans toucher au code.
 *
 * @phpstan-type Acte array{type: string, domiciliation: bool, title: string, reference: string, ville: string, fait_le: string, termine: bool, centre: array<string, string>, client: array<string, string>, formule: string, bureau: string|null, du: string, au: string, duree_mois: int, prix_ht: string, prix_ttc: string, taux_tva: string, timbre: string, majoration: string|null, echeance_jours: int, preavis_mois: int, horaires: string}
 */
final class Actes
{
    /**
     * @return Acte
     */
    public static function contrat(Contrat $contrat): array
    {
        return self::donnees($contrat, 'contrat', $contrat->date_debut);
    }

    /**
     * @return Acte
     */
    public static function attestation(Contrat $contrat, ?CarbonImmutable $le = null): array
    {
        return self::donnees($contrat, 'attestation', $le ?? CarbonImmutable::today());
    }

    /**
     * Nom de fichier sans extension : Contrat-411001-2026-10-01, Attestation-domiciliation-411001-2026-12-22.
     */
    public static function nomFichier(Contrat $contrat, string $type, ?CarbonImmutable $le = null): string
    {
        $compte = $contrat->client->compte_comptable;

        return $type === 'attestation'
            ? 'Attestation-domiciliation-'.$compte.'-'.($le ?? CarbonImmutable::today())->format('Y-m-d')
            : 'Contrat-'.$compte.'-'.$contrat->date_debut->format('Y-m-d');
    }

    /**
     * @return Acte
     */
    private static function donnees(Contrat $contrat, string $type, CarbonImmutable $faitLe): array
    {
        $contrat->loadMissing(['client', 'formule', 'bureau']);
        $centre = Centre::current();
        $client = $contrat->client;
        $formule = $contrat->formule;
        $domiciliation = $formule->estDomiciliation();

        $prix = $contrat->prixMensuelEffectif();
        $taux = (int) config('citywork.tva_basis_points');

        return [
            'type' => $type,
            'domiciliation' => $domiciliation,
            'title' => $type === 'attestation'
                ? __('actes.attestation.title')
                : ($domiciliation ? __('actes.contrat.title_domiciliation') : __('actes.contrat.title_location')),
            'reference' => __('actes.reference', ['compte' => $client->compte_comptable, 'date' => $contrat->date_debut->format('Ymd')]),
            'ville' => (string) config('citywork.ville'),
            'fait_le' => Fmt::date($faitLe),
            'termine' => $contrat->date_fin->lessThan($faitLe->startOfDay()),
            'centre' => [
                'nom' => (string) $centre->nom,
                'representant' => (string) ($centre->representant_legal ?? ''),
                'matricule_fiscal' => (string) ($centre->matricule_fiscal ?? ''),
                'adresse' => (string) ($centre->adresse ?? ''),
                'telephone' => (string) ($centre->telephone ?? ''),
                'email' => (string) ($centre->email ?? ''),
            ],
            'client' => [
                'raison_sociale' => (string) $client->raison_sociale,
                'contact' => (string) ($client->contact ?? ''),
                'identifiant_fiscal' => (string) ($client->identifiant_fiscal ?? ''),
                'adresse' => (string) ($client->adresse ?? ''),
                'telephone' => (string) ($client->telephone ?? ''),
                'email' => (string) ($client->email ?? ''),
                'compte' => (string) $client->compte_comptable,
            ],
            'formule' => $formule->nom,
            'bureau' => $contrat->bureau?->intitule,
            'du' => Fmt::date($contrat->date_debut),
            'au' => Fmt::date($contrat->date_fin),
            'duree_mois' => max(1, (int) $contrat->date_debut->diffInMonths($contrat->date_fin->addDay())),
            'prix_ht' => $prix->format(),
            'prix_ttc' => $prix->plus($prix->percent($taux))->format(),
            'taux_tva' => Percent::format($taux),
            'timbre' => Money::ofMillimes((int) config('citywork.timbre_millimes'))->format(),
            'majoration' => $formule->majoration > 0 ? $formule->majorationLabel() : null,
            'echeance_jours' => (int) config('citywork.echeance_jours'),
            'preavis_mois' => (int) config('citywork.preavis_mois'),
            'horaires' => (string) ($centre->horaires ?? ''),
        ];
    }
}
