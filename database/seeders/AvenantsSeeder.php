<?php

namespace Database\Seeders;

use App\Enums\StatutContrat;
use App\Models\Avenant;
use App\Models\Contrat;
use App\Models\User;
use App\Services\Avenants;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Seeder;

/**
 * Avenants de démonstration : une hausse de redevance appliquée (nouvelle période au 1er du mois
 * prochain), un avenant en attente de signature pour le client du portail et un brouillon
 * ajoutant une place de parking. Aucun e-mail ni facture.
 */
class AvenantsSeeder extends Seeder
{
    public function run(): void
    {
        if (Avenant::query()->exists()) {
            return;
        }
        $service = app(Avenants::class);
        $admin = User::query()->where('email', 'admin@citywork.tn')->first();
        $portailClient = User::query()->where('email', 'portail@citywork.tn')->value('client_id');
        $effet = CarbonImmutable::today()->addMonthNoOverflow()->startOfMonth();

        $candidats = Contrat::query()->with(['formule', 'services'])->where('statut', StatutContrat::Actif->value)
            ->whereNull('resiliation_statut')
            ->whereDate('date_debut', '<', $effet->toDateString())->whereDate('date_fin', '>', $effet->addMonths(2)->toDateString())
            ->orderBy('id')->get();
        $portail = $candidats->firstWhere('client_id', $portailClient);
        $autres = $candidats->where('client_id', '!=', $portailClient)->values();

        try {
            if ($a = $autres->get(0)) {
                $avenant = $service->creer($a, [
                    'date_effet' => $effet->toDateString(), 'change_prix' => true,
                    'prix_mensuel' => $a->prixMensuelEffectif()->increaseBy(500),
                    'clause' => 'Révision de la redevance convenue entre les parties à la suite de l’extension des horaires d’accès.',
                ], $admin);
                $service->appliquer($avenant, $admin, true);
            }
            if ($portail !== null) {
                $avenant = $service->creer($portail, [
                    'date_effet' => $effet->toDateString(),
                    'services' => [['service_id' => null, 'designation' => 'Casier sécurisé', 'unite' => 'mois', 'quantite' => 1, 'prix_unitaire' => 15_000]],
                ], $admin);
                $avenant->update(['statut' => Avenant::ENVOYE]);
            }
            if ($b = $autres->get(1)) {
                $service->creer($b, [
                    'date_effet' => $effet->addMonth()->toDateString(),
                    'services' => [['service_id' => null, 'designation' => 'Place de parking', 'unite' => 'mois', 'quantite' => 1, 'prix_unitaire' => Money::ofMillimes(60_000)->millimes]],
                    'date_fin' => $b->date_fin->addMonths(6)->toDateString(),
                ], $admin);
            }
        } catch (DomainException) {
            // Données de démonstration incomplètes (bureau occupé…) : on n'insiste pas.
        }
    }
}
