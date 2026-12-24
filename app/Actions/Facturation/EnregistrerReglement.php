<?php

namespace App\Actions\Facturation;

use App\Enums\ModeReglement;
use App\Models\Facture;
use App\Models\Reglement;
use App\Support\Money;
use App\Support\RetenueSource;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un règlement (partiel autorisé, jamais supérieur au reste) et met à jour
 * le statut de la facture. La facture est verrouillée pendant la vérification pour que
 * deux saisies simultanées ne dépassent pas le net à payer.
 */
class EnregistrerReglement
{
    /**
     * @param  array{date: CarbonImmutable|string, mode: ModeReglement, montant: Money, reference?: string|null, numero?: string|null, banque?: string|null, echeance?: CarbonImmutable|string|null, source?: string, rapproche_le?: CarbonImmutable|string|null, rs_taux?: int|null, rs_base?: string|null, certificat_recu_le?: CarbonImmutable|string|null}  $data
     */
    public function handle(Facture $facture, array $data): Reglement
    {
        return DB::transaction(function () use ($facture, $data) {
            $facture = Facture::query()->whereKey($facture->id)->lockForUpdate()->firstOrFail();

            if (! $facture->statut->estOuverte()) {
                throw new DomainException(__('factures.errors.not_open', ['numero' => $facture->numero]));
            }
            if (! $data['montant']->isPositive()) {
                throw new DomainException(__('factures.errors.amount_positive'));
            }
            if ($data['montant']->greaterThan($facture->reste())) {
                throw new DomainException(__('factures.errors.over_rest', ['reste' => $facture->reste()->format()]));
            }

            $mode = $data['mode'];
            $retenue = $mode->estRetenue();
            $certificat = $retenue ? (trim((string) ($data['numero'] ?? '')) ?: null) : null;
            $reglement = $facture->reglements()->create([
                'date' => $data['date'],
                'mode' => $mode,
                'montant' => $data['montant'],
                'reference' => $data['reference'] ?? null,
                'numero' => $mode->exigeNumero() ? ($data['numero'] ?? null) : $certificat,
                'banque' => $mode->exigeNumero() ? ($data['banque'] ?? null) : null,
                'echeance' => $mode->exigeEcheance() ? ($data['echeance'] ?? null) : null,
                'source' => $data['source'] ?? 'manuel',
                'rapproche_le' => $retenue ? null : ($data['rapproche_le'] ?? null),
                // Retenue à la source : taux et base mémorisés ; un n° de certificat saisi vaut réception.
                'rs_taux' => $retenue ? ($data['rs_taux'] ?? null) : null,
                'rs_base' => $retenue && isset($data['rs_taux']) ? ($data['rs_base'] ?? RetenueSource::TTC) : null,
                'certificat_recu_le' => $retenue ? ($data['certificat_recu_le'] ?? ($certificat !== null ? $data['date'] : null)) : null,
                'saisi_par' => auth()->id(),
            ]);

            $facture->recalculer();

            return $reglement;
        });
    }
}
