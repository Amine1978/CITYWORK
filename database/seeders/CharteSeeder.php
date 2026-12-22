<?php

namespace Database\Seeders;

use App\Models\Centre;
use App\Services\Marque;
use App\Support\Charte\ExtracteurPalette;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Logo officiel (resources/brand) et charte tirée de ses couleurs, pour la démonstration.
 */
class CharteSeeder extends Seeder
{
    public function run(Marque $marque, ExtracteurPalette $extracteur): void
    {
        $source = resource_path('brand/citywork-logo.png');
        if (! is_file($source) || Centre::current()->logo !== null) {
            return;
        }

        // Copie temporaire : le téléversement passe par le même contrôle que l'écran.
        $copie = tempnam(sys_get_temp_dir(), 'logo');
        copy($source, (string) $copie);
        $marque->enregistrer(new UploadedFile((string) $copie, 'citywork-logo.png', 'image/png', null, true), 'logo');
        @unlink((string) $copie);

        $proposition = $extracteur->depuisFichier($source, 'image/png')['proposition'] ?? null;
        if ($proposition !== null) {
            Centre::current()->update(['charte' => $proposition]);
        }
    }
}
