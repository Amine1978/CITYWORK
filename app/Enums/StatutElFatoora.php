<?php

namespace App\Enums;

/**
 * Suivi d'une pièce (facture ou avoir) auprès d'El Fatoora (TTN).
 */
enum StatutElFatoora: string
{
    /** Données manquantes ou invalides (matricule du centre, identifiant du client…). */
    case ACompleter = 'a_completer';
    /** XML prêt, pas de certificat dans l'application : signature avec la clé USB puis import. */
    case ASigner = 'a_signer';
    /** Signé, en attente d'envoi. */
    case EnAttente = 'en_attente';
    /** Déposé chez TTN, en attente du résultat. */
    case Envoyee = 'envoyee';
    case Validee = 'validee';
    case Rejetee = 'rejetee';
    /** Incident technique (connexion, réponse illisible) : nouvel essai automatique. */
    case Erreur = 'erreur';

    public function label(): string
    {
        return __('elfatoora.statuts.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Validee => 'success',
            self::Envoyee, self::EnAttente => 'info',
            self::ASigner, self::ACompleter => 'warning',
            self::Rejetee, self::Erreur => 'danger',
        };
    }

    /** Une action est attendue (compléter, signer, corriger). */
    public function bloquee(): bool
    {
        return in_array($this, [self::ACompleter, self::ASigner, self::Rejetee], true);
    }

    /** La pièce peut (de nouveau) être préparée et envoyée. */
    public function envoyable(): bool
    {
        return $this !== self::Validee && $this !== self::Envoyee;
    }
}
