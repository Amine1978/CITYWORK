<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Service mensuel d'un contrat (parking, casier, poste supplémentaire…), facturé chaque mois
 * avec la redevance, au prorata des jours comme elle.
 *
 * @property int $id
 * @property int $contrat_id
 * @property int|null $service_id
 * @property string $designation
 * @property string|null $unite
 * @property int $quantite
 * @property Money $prix_unitaire HT par mois
 */
class ContratService extends Model
{
    protected $fillable = ['contrat_id', 'service_id', 'designation', 'unite', 'quantite', 'prix_unitaire'];

    protected function casts(): array
    {
        return ['prix_unitaire' => MoneyCast::class, 'quantite' => 'integer'];
    }

    /**
     * @return BelongsTo<Contrat, $this>
     */
    public function contrat(): BelongsTo
    {
        return $this->belongsTo(Contrat::class);
    }

    public function montant(): Money
    {
        return $this->prix_unitaire->times($this->quantite);
    }

    /**
     * @return array{service_id: int|null, designation: string, unite: string|null, quantite: int, prix_unitaire: int}
     */
    public function enTableau(): array
    {
        return ['service_id' => $this->service_id, 'designation' => $this->designation, 'unite' => $this->unite, 'quantite' => $this->quantite, 'prix_unitaire' => $this->prix_unitaire->millimes];
    }
}
