<?php

namespace App\Services\Paiement;

/**
 * État d'un paiement selon le prestataire : payé (avec le montant encaissé), échoué ou
 * encore en attente.
 */
final class Verification
{
    public const PAYE = 'paye';

    public const ECHOUE = 'echoue';

    public const EN_ATTENTE = 'en_attente';

    public function __construct(
        public readonly string $statut,
        public readonly ?int $montant = null,
        public readonly ?string $moyen = null,
        public readonly ?string $message = null,
    ) {}

    public function paye(): bool
    {
        return $this->statut === self::PAYE;
    }
}
