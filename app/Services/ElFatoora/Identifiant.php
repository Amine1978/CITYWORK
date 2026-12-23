<?php

namespace App\Services\ElFatoora;

/**
 * Identifiant d'un partenaire TEIF : matricule fiscal (I-01), CIN (I-02) ou carte de séjour (I-03).
 * Le matricule s'écrit sans séparateur : 7 chiffres, clé, code TVA, catégorie, établissement
 * (« 1234567/A/B/M/000 » devient « 1234567ABM000 »).
 */
final class Identifiant
{
    public const MATRICULE = 'I-01';

    public const CIN = 'I-02';

    public const CARTE_SEJOUR = 'I-03';

    private const MF_COMPLET = '/^[0-9]{7}[ABCDEFGHJKLMNPQRSTVWXYZ][ABDNP][CMNPE][0-9]{3}$/';

    private const MF_COURT = '/^[0-9]{7}[ABCDEFGHJKLMNPQRSTVWXYZ]$/';

    private function __construct(public readonly string $type, public readonly string $valeur) {}

    public static function normaliser(?string $valeur): string
    {
        return strtoupper((string) preg_replace('/[\s\/.\-]+/', '', (string) $valeur));
    }

    /** Matricule fiscal tunisien (forme complète de 13 caractères, ou 8 caractères). */
    public static function matricule(?string $valeur): ?self
    {
        $v = self::normaliser($valeur);

        return preg_match(self::MF_COMPLET, $v) || preg_match(self::MF_COURT, $v) ? new self(self::MATRICULE, $v) : null;
    }

    /** Identifiant d'un client : matricule fiscal, sinon CIN (8 chiffres), sinon carte de séjour (9 chiffres). */
    public static function client(?string $valeur): ?self
    {
        if ($mf = self::matricule($valeur)) {
            return $mf;
        }
        $v = self::normaliser($valeur);

        return match (true) {
            (bool) preg_match('/^[0-9]{8}$/', $v) => new self(self::CIN, $v),
            (bool) preg_match('/^[0-9]{9}$/', $v) => new self(self::CARTE_SEJOUR, $v),
            default => null,
        };
    }

    public function estPersonnePhysique(): bool
    {
        return $this->type !== self::MATRICULE;
    }
}
