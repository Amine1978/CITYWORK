<?php

namespace App\Services\ElFatoora\Canal;

use App\Models\FactureElectronique;

/**
 * Canal d'échange avec El Fatoora : dépôt du XML signé, puis consultation du résultat.
 */
interface Canal
{
    /**
     * Dépose le XML TEIF signé ; retourne l'identifiant de dépôt (idSaveEfact).
     */
    public function deposer(FactureElectronique $piece, string $xmlSigne): string;

    /**
     * Résultat du traitement, ou null s'il n'est pas encore disponible.
     */
    public function consulter(FactureElectronique $piece): ?ResultatTtn;
}
