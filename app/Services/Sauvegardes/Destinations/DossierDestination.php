<?php

namespace App\Services\Sauvegardes\Destinations;

use App\Models\SauvegardeDestination;
use RuntimeException;

/**
 * Dossier du serveur : second disque, partage réseau monté (NAS), clé de sauvegarde…
 */
class DossierDestination implements Destination
{
    public function __construct(private readonly SauvegardeDestination $destination) {}

    public function envoyer(string $chemin, string $nom): string
    {
        $cible = $this->dossier().DIRECTORY_SEPARATOR.$nom;
        if (! @copy($chemin, $cible.'.part') || ! @rename($cible.'.part', $cible)) {
            @unlink($cible.'.part');
            throw new RuntimeException(__('sauvegardes.errors.ecriture', ['dossier' => $this->dossier()]));
        }

        return $cible;
    }

    public function supprimer(string $idDistant): void
    {
        // Seulement un fichier d'archive de ce dossier.
        if (dirname($idDistant) === $this->dossier() && str_starts_with(basename($idDistant), 'citywork-') && is_file($idDistant)) {
            @unlink($idDistant);
        }
    }

    public function tester(): void
    {
        $dossier = $this->dossier();
        if (! is_dir($dossier) && ! @mkdir($dossier, 0750, true)) {
            throw new RuntimeException(__('sauvegardes.errors.dossier_absent', ['dossier' => $dossier]));
        }
        $test = $dossier.DIRECTORY_SEPARATOR.'.citywork-test';
        if (@file_put_contents($test, 'ok') === false) {
            throw new RuntimeException(__('sauvegardes.errors.ecriture', ['dossier' => $dossier]));
        }
        @unlink($test);
    }

    private function dossier(): string
    {
        $dossier = rtrim($this->destination->cfg('chemin'), '/\\');
        if ($dossier === '') {
            throw new RuntimeException(__('sauvegardes.errors.config', ['champ' => __('sauvegardes.champs.chemin')]));
        }
        if (! is_dir($dossier)) {
            @mkdir($dossier, 0750, true);
        }

        return $dossier;
    }
}
