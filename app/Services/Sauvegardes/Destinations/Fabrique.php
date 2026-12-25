<?php

namespace App\Services\Sauvegardes\Destinations;

use App\Models\SauvegardeDestination;
use LogicException;

/**
 * Connecteur d'une destination selon son type.
 */
class Fabrique
{
    public function pour(SauvegardeDestination $destination): Destination
    {
        return match ($destination->type) {
            'dossier' => new DossierDestination($destination),
            'sftp', 'ftp' => new CurlDestination($destination),
            's3' => new S3Destination($destination),
            'gdrive' => new GoogleDriveDestination($destination),
            'dropbox' => new DropboxDestination($destination),
            'onedrive' => new OneDriveDestination($destination),
            default => throw new LogicException('Destination sans envoi : '.$destination->type),
        };
    }

    public function oauth(SauvegardeDestination $destination): OAuthDestination
    {
        $connecteur = $this->pour($destination);
        if (! $connecteur instanceof OAuthDestination) {
            throw new LogicException('Destination sans OAuth : '.$destination->type);
        }

        return $connecteur;
    }
}
