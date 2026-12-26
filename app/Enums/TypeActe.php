<?php

namespace App\Enums;

/**
 * Modèles de documents modifiables : un par type d'acte.
 */
enum TypeActe: string
{
    case ContratDomiciliation = 'contrat_domiciliation';
    case ContratLocation = 'contrat_location';
    case Attestation = 'attestation';
    case Resiliation = 'resiliation';
    case Avenant = 'avenant';

    public function label(): string
    {
        return __('modeles.types.'.$this->value);
    }

    /** Contrat : texte en articles numérotés ; attestation : un seul texte. */
    public function aDesArticles(): bool
    {
        return $this !== self::Attestation;
    }

    /**
     * Champs utilisables dans ce modèle (voir modeles.fields.*).
     *
     * @return list<string>
     */
    public function champs(): array
    {
        $communs = ['centre', 'centre_adresse', 'centre_matricule', 'representant', 'client', 'client_identifiant',
            'client_adresse', 'client_contact', 'formule', 'du', 'au', 'ville', 'fait_le', 'reference'];

        return match ($this) {
            self::Attestation => [...$communs, 'domiciliee', 'nature_contrat'],
            self::Resiliation => [...$communs, 'bureau', 'nature_contrat', 'domiciliation', 'preavis_mois',
                'date_demande', 'date_sortie', 'fin_initiale', 'initiative', 'motif'],
            self::Avenant => [...$communs, 'bureau', 'nature_contrat', 'numero', 'date_effet', 'ancienne_formule', 'nouvelle_formule',
                'ancien_prix_ht', 'nouveau_prix_ht', 'nouveau_prix_ttc', 'prix_formule', 'ancien_bureau', 'nouveau_bureau', 'ancienne_fin', 'nouvelle_fin',
                'services', 'sans_services', 'clause', 'prorata', 'taux_tva', 'timbre', 'echeance_jours'],
            default => [...$communs, 'bureau', 'duree_mois', 'prix_ht', 'prix_ttc', 'taux_tva', 'timbre', 'majoration', 'echeance_jours', 'preavis_mois', 'horaires'],
        };
    }
}
