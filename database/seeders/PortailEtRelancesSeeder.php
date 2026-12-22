<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StatutRelance;
use App\Models\Client;
use App\Models\Relance;
use App\Models\User;
use App\Services\Relances;
use Illuminate\Database\Seeder;

/**
 * Démonstration de la phase 6 : un compte du portail (client domicilié) et quelques
 * relances déjà envoyées sur les factures en retard.
 */
class PortailEtRelancesSeeder extends Seeder
{
    public function run(Relances $relances): void
    {
        $client = Client::query()->where('raison_sociale', 'Kairouan Textile')->first()
            ?? Client::query()->whereNotNull('email')->orderBy('id')->first();
        if ($client !== null && $client->compte()->doesntExist()) {
            $user = User::query()->firstOrCreate(['email' => 'portail@citywork.tn'], [
                'name' => $client->contact ?: $client->raison_sociale,
                'password' => DemoSeeder::PASSWORD,
                'is_active' => true,
            ]);
            $user->forceFill(['client_id' => $client->id, 'email_verified_at' => now()])->save();
            $user->syncRoles([Role::Client->value]);
        }

        if (Relance::query()->exists()) {
            return;
        }

        // Relances déjà envoyées : une sur les deux premières factures en retard, deux sur la plus ancienne.
        $retards = $relances->enRetard()->whereHas('client', fn ($q) => $q->whereNotNull('email'))->limit(3)->get();
        foreach ($retards as $i => $facture) {
            $fois = $i === 0 ? 2 : ($i === 1 ? 1 : 0);
            for ($n = 0; $n < $fois; $n++) {
                $facture->loadCount(['relances as relances_envoyees']);
                $b = $relances->brouillon($facture, $facture->echeance->addDays(5 + 10 * $n));
                $date = $facture->echeance->addDays(5 + 10 * $n)->setTime(9, 30);
                $relance = $facture->relances()->create([
                    'niveau' => $b['niveau'], 'canal' => 'email', 'destinataire' => (string) $b['destinataire'],
                    'objet' => $b['objet'], 'message' => $b['message'], 'montant' => $facture->reste(),
                    'statut' => StatutRelance::Envoyee, 'envoyee_le' => $date, 'automatique' => $n > 0,
                    'envoye_par' => $n === 0 ? User::query()->where('email', 'admin@citywork.tn')->value('id') : null,
                ]);
                $relance->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
            }
        }
    }
}
