<?php

namespace App\Services\Mobile;

/**
 * Issue d'un envoi : envoyé, simulé ou en échec (avec la référence du fournisseur).
 */
final class Resultat
{
    public const ENVOYE = 'envoye';

    public const SIMULE = 'simule';

    public const ECHEC = 'echec';

    public function __construct(
        public readonly string $statut,
        public readonly ?string $reference = null,
        public readonly ?string $erreur = null,
    ) {}

    public static function envoye(?string $reference): self
    {
        return new self(self::ENVOYE, $reference);
    }

    public static function echec(string $erreur): self
    {
        return new self(self::ECHEC, null, mb_substr($erreur, 0, 500));
    }

    public function reussi(): bool
    {
        return $this->statut !== self::ECHEC;
    }
}
