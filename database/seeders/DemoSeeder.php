<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Centre;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration. Mot de passe de tous les comptes : « citywork2026 ».
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'citywork2026';

    public function run(): void
    {
        $centre = Centre::query()->updateOrCreate([], [
            'nom' => 'CITYWORK',
            'representant_legal' => 'Nadia Ben Salah',
            'matricule_fiscal' => '1234567/A/B/M/000',
            'adresse' => 'Immeuble Le Prestige, Rue du Lac Malaren, Les Berges du Lac, 1053 Tunis',
            'telephone' => '+216 71 000 000',
            'email' => 'contact@citywork.tn',
            'horaires' => 'Du lundi au vendredi, 8 h 30 – 18 h ; samedi 9 h – 13 h',
            'modele_facture' => 'moderne',
            'cheque_retard_jours' => 10,
            'infos' => [
                ['cle' => 'RIB', 'valeur' => 'TN59 1000 6035 1835 9847 8831'],
                ['cle' => 'Registre de commerce', 'valeur' => 'B0112342019'],
                ['cle' => 'Site web', 'valeur' => 'www.citywork.tn'],
            ],
        ]);

        if ($centre->filiales()->doesntExist()) {
            $centre->filiales()->create([
                'nom' => 'CITYWORK Sfax',
                'adresse' => 'Route de Tunis km 2, 3000 Sfax',
                'telephone' => '+216 74 000 000',
                'email' => 'sfax@citywork.tn',
                'position' => 0,
            ]);
        }

        $accounts = [
            ['Administrateur CITYWORK', 'admin@citywork.tn', Role::Admin],
            ['Salma Accueil', 'accueil@citywork.tn', Role::Accueil],
            ['Mehdi Comptable', 'compta@citywork.tn', Role::Comptable],
        ];

        foreach ($accounts as [$name, $email, $role]) {
            $user = User::query()->firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => self::PASSWORD,
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
            $user->syncRoles([$role->value]);
        }

        $this->call(ReferentielsSeeder::class);
        $this->call(FacturationSeeder::class);
        $this->call(TresorerieSeeder::class);
        $this->call(PortailEtRelancesSeeder::class);
        $this->call(CharteSeeder::class);
        $this->call(SallesSeeder::class);
        $this->call(ServicesSeeder::class);
        $this->call(ProspectsSeeder::class);
        $this->call(DemandesSeeder::class);
        $this->call(VisiteursSeeder::class);
        $this->call(AvenantsSeeder::class);
        $this->call(ObjectifsSeeder::class);
        $this->call(DepensesSeeder::class);
    }
}
