<?php

namespace App\Support;

use App\Enums\ModeleFacture;
use App\Enums\StatutElFatoora;
use App\Enums\StatutFacture;
use App\Models\AvisEcheance;
use App\Models\Avoir;
use App\Models\Centre;
use App\Models\Devis;
use App\Models\DevisLigne;
use App\Models\Facture;
use App\Models\FactureElectronique;
use App\Models\FactureLigne;
use App\Models\Reglement;

/**
 * Prépare le contenu d'une pièce (facture, devis, avoir) pour le gabarit commun
 * resources/views/documents/piece.blade.php, utilisé par l'aperçu, l'impression et,
 * en phase 4, le PDF et le Word.
 *
 * @phpstan-type Doc array{kind: string, title: string, modele: string, stamp: array{label: string, tone: string}|null, emetteur: array{nom: string, lignes: list<string>}, destinataire: array{label: string, nom: string, lignes: list<string>}, meta: list<array{0: string, 1: string}>, lignes: list<array{designation: string, quantite: string, pu: string, montant: string}>, totaux: list<array{0: string, 1: string, 2: bool}>, reglements: list<array{0: string, 1: string, 2: string, 3: string}>, reste: string|null, notes: list<string>, signature: string|null, ttn?: array{reference: string, qr: string|null, mention: string, simulation: bool}|null}
 */
final class Documents
{
    /**
     * @return Doc
     */
    public static function facture(Facture $facture, ?ModeleFacture $modele = null): array
    {
        $facture->loadMissing(['lignes', 'reglements', 'devis:id,numero', 'avoir', 'electronique']);
        $c = $facture->client_snapshot;

        $meta = [
            [__('factures.doc.date'), Fmt::date($facture->date)],
            [__('factures.doc.echeance'), Fmt::date($facture->echeance)],
        ];
        if ($facture->vientDUnMemoire() && $facture->memoire_date !== null) {
            $meta[] = [__('factures.doc.memoire_ref'), __('factures.doc.memoire_ref_value', ['numero' => $facture->memoire_numero, 'date' => Fmt::date($facture->memoire_date)])];
        }
        if ($facture->devis) {
            $meta[] = [__('factures.doc.quote_ref'), $facture->devis->numero];
        }

        $memoire = $facture->estMemoire();
        $stamp = match (true) {
            $facture->statut === StatutFacture::Annulee => ['label' => __($memoire ? 'factures.doc.memoire_cancelled_stamp' : 'factures.doc.cancelled_stamp'), 'tone' => 'danger'],
            $facture->statut === StatutFacture::Payee => ['label' => __($memoire ? 'factures.doc.memoire_paid_stamp' : 'factures.doc.paid_stamp'), 'tone' => 'success'],
            default => null,
        };

        $notes = [__('factures.doc.currency_note')];
        if ($memoire) {
            $notes[] = $facture->statut === StatutFacture::Annulee && $facture->motif_annulation
                ? __('factures.doc.memoire_cancelled', ['motif' => $facture->motif_annulation])
                : __('factures.doc.memoire_note');
        }
        if ($facture->statut->estOuverte()) {
            $notes[] = __('factures.doc.payment_terms', ['date' => Fmt::date($facture->echeance)]);
        }
        if ($facture->avoir?->partiel) {
            $notes[] = __('factures.partial_credit', ['numero' => $facture->avoir->numero, 'montant' => $facture->avoir->net->format(), 'date' => Fmt::date($facture->avoir->date)]);
        } elseif ($facture->avoir) {
            $notes[] = __('factures.cancelled_by', ['numero' => $facture->avoir->numero, 'date' => Fmt::date($facture->avoir->date)]);
        }

        return [
            'kind' => 'facture',
            'title' => $facture->titre(),
            'modele' => ($modele ?? $facture->modele)->value,
            'stamp' => $stamp,
            'emetteur' => self::emetteur($facture->centre_snapshot),
            'destinataire' => self::destinataire(__($memoire ? 'factures.memoire.addressed_to' : 'factures.doc.billed_to'), $c),
            'meta' => $meta,
            'lignes' => $facture->lignes->map(fn (FactureLigne $l) => self::ligne($l->designation, $l->quantite, $l->unite, $l->prix_unitaire, $l->montant))->values()->all(),
            'totaux' => self::totaux($facture->total_ht, $facture->taux_tva, $facture->tva, $facture->timbre, $facture->net),
            'reglements' => $facture->reglements->map(fn (Reglement $r) => [
                Fmt::date($r->date), $r->mode->label(), $r->referenceComplete(), $r->montant->format(),
            ])->values()->all(),
            'reste' => $facture->reglements->isNotEmpty() ? $facture->reste()->format() : null,
            'notes' => $notes,
            'signature' => null,
            'ttn' => self::ttn($facture->electronique),
        ];
    }

    /**
     * @return Doc
     */
    public static function devis(Devis $devis, ?ModeleFacture $modele = null): array
    {
        $devis->loadMissing(['lignes', 'client', 'prospect']);
        $client = $devis->client;
        $prospect = $devis->prospect;

        return [
            'kind' => 'devis',
            'title' => __('devis.quote_n', ['numero' => $devis->numero]),
            'modele' => ($modele ?? ModeleFacture::parDefaut())->value,
            'stamp' => null,
            'emetteur' => self::emetteur(self::centreActuel()),
            // Destinataire : le client, ou le prospect tant qu'il n'est pas devenu client.
            'destinataire' => self::destinataire(__('factures.doc.billed_to'), $client !== null ? [
                'raison_sociale' => $client->raison_sociale,
                'identifiant_fiscal' => $client->identifiant_fiscal,
                'adresse' => $client->adresse,
                'telephone' => $client->telephone,
                'email' => $client->email,
                'compte_comptable' => $client->compte_comptable,
            ] : [
                'raison_sociale' => $prospect?->libelle(),
                'telephone' => $prospect?->telephone,
                'email' => $prospect?->email,
            ]),
            'meta' => [
                [__('factures.doc.date'), Fmt::date($devis->date)],
                [__('devis.columns.valid_until'), Fmt::date($devis->valable_jusqu_au)],
            ],
            'lignes' => $devis->lignes->map(fn (DevisLigne $l) => self::ligne($l->designation, $l->quantite, $l->unite, $l->prix_unitaire, $l->montant))->values()->all(),
            'totaux' => self::totaux($devis->total_ht, $devis->taux_tva, $devis->tva, $devis->timbre, $devis->net),
            'reglements' => [],
            'reste' => null,
            'notes' => [__('factures.doc.currency_note')],
            'signature' => __('devis.agreement'),
        ];
    }

    /**
     * @return Doc
     */
    public static function avoir(Avoir $avoir, ?ModeleFacture $modele = null): array
    {
        $facture = $avoir->facture;
        $designation = $avoir->partiel && $avoir->designation
            ? $avoir->designation
            : __('factures.credit_note_for', ['numero' => $facture->numero, 'date' => Fmt::date($facture->date)]);

        return [
            'kind' => 'avoir',
            'title' => __('factures.credit_note_n', ['numero' => $avoir->numero]),
            'modele' => ($modele ?? $facture->modele)->value,
            'stamp' => null,
            'emetteur' => self::emetteur($facture->centre_snapshot),
            'destinataire' => self::destinataire(__('factures.doc.billed_to'), $facture->client_snapshot),
            'meta' => [
                [__('factures.doc.date'), Fmt::date($avoir->date)],
                [__('factures.doc.invoice_ref'), $facture->numero],
                [__('factures.doc.motif'), $avoir->motif],
            ],
            'lignes' => [self::ligne($designation, 1, null, $avoir->total_ht, $avoir->total_ht)],
            'totaux' => self::totaux($avoir->total_ht, $avoir->taux_tva, $avoir->tva, $avoir->timbre, $avoir->net, credit: true),
            'reglements' => [],
            'reste' => null,
            'notes' => [__('factures.doc.currency_note')],
            'signature' => null,
            'ttn' => self::ttn($avoir->electronique),
        ];
    }

    /**
     * Avis d'échéance : même présentation que la facture, sans valeur comptable.
     *
     * @return Doc
     */
    public static function avisEcheance(AvisEcheance $avis, ?ModeleFacture $modele = null): array
    {
        $rib = collect(Centre::current()->infos ?? [])->first(fn (array $i) => mb_strtoupper(trim($i['cle'])) === 'RIB')['valeur'] ?? null;
        $notes = [__('factures.doc.currency_note'), __('avis.doc.not_invoice')];
        $notes[] = $avis->estAnnule()
            ? __('avis.doc.cancelled', ['motif' => (string) $avis->motif_annulation])
            : ($rib ? __('avis.doc.payment_rib', ['date' => Fmt::date($avis->echeance), 'rib' => $rib, 'numero' => $avis->numero])
                : __('avis.doc.payment', ['date' => Fmt::date($avis->echeance), 'numero' => $avis->numero]));

        return [
            'kind' => 'avis',
            'title' => __('avis.doc.title', ['numero' => $avis->numero]),
            'modele' => ($modele ?? ModeleFacture::parDefaut())->value,
            'stamp' => $avis->estAnnule() ? ['label' => __('avis.doc.cancelled_stamp'), 'tone' => 'danger'] : null,
            'emetteur' => self::emetteur($avis->centre_snapshot),
            'destinataire' => self::destinataire(__('avis.doc.addressed_to'), $avis->client_snapshot),
            'meta' => [
                [__('factures.doc.date'), Fmt::date($avis->date)],
                [__('avis.doc.period'), $avis->moisLabel().' ('.Fmt::date($avis->periode_du).' – '.Fmt::date($avis->periode_au).')'],
                [__('avis.doc.due'), Fmt::date($avis->echeance)],
            ],
            'lignes' => $avis->lignes
                ? array_map(fn (array $l) => self::ligne($l['designation'], 1, null, Money::ofMillimes($l['montant']), Money::ofMillimes($l['montant'])), $avis->lignes)
                : [self::ligne($avis->designation, 1, null, $avis->total_ht, $avis->total_ht)],
            'totaux' => self::totaux($avis->total_ht, $avis->taux_tva, $avis->tva, $avis->timbre, $avis->net),
            'reglements' => [],
            'reste' => null,
            'notes' => $notes,
            'signature' => null,
        ];
    }

    /**
     * Mention El Fatoora d'une pièce validée par TTN : référence et cachet visible (QR code).
     *
     * @return array{reference: string, qr: string|null, mention: string, simulation: bool}|null
     */
    private static function ttn(?FactureElectronique $e): ?array
    {
        if (! $e || $e->statut !== StatutElFatoora::Validee || ! $e->reference_ttn) {
            return null;
        }

        return [
            'reference' => $e->reference_ttn,
            'qr' => $e->qrDataUri(),
            'mention' => __('elfatoora.pdf.copie', ['reference' => $e->reference_ttn]),
            'simulation' => $e->mode === 'simulation',
        ];
    }

    /**
     * @param  array<string, string|null>  $centre
     * @return array{nom: string, lignes: list<string>}
     */
    private static function emetteur(array $centre): array
    {
        return [
            'nom' => (string) ($centre['nom'] ?? 'CITYWORK'),
            'lignes' => array_values(array_filter([
                $centre['adresse'] ?? null,
                filled($centre['telephone'] ?? null) ? __('factures.doc.tel', ['tel' => $centre['telephone']]) : null,
                $centre['email'] ?? null,
                filled($centre['matricule_fiscal'] ?? null) ? __('factures.doc.mf', ['mf' => $centre['matricule_fiscal']]) : null,
            ], 'filled')),
        ];
    }

    /**
     * @param  array<string, string|null>  $client
     * @return array{label: string, nom: string, lignes: list<string>}
     */
    private static function destinataire(string $label, array $client): array
    {
        return [
            'label' => $label,
            'nom' => (string) ($client['raison_sociale'] ?? ''),
            'lignes' => array_values(array_filter([
                filled($client['identifiant_fiscal'] ?? null) ? __('factures.doc.mf_cin', ['mf' => $client['identifiant_fiscal']]) : null,
                $client['adresse'] ?? null,
                filled($client['telephone'] ?? null) ? __('factures.doc.tel', ['tel' => $client['telephone']]) : null,
                $client['email'] ?? null,
                filled($client['compte_comptable'] ?? null) ? __('factures.doc.account', ['compte' => $client['compte_comptable']]) : null,
            ], 'filled')),
        ];
    }

    /**
     * @return array{designation: string, quantite: string, pu: string, montant: string}
     */
    private static function ligne(string $designation, int $quantite, ?string $unite, Money $pu, Money $montant): array
    {
        $unites = __('factures.doc.units');

        return [
            'designation' => $designation,
            'quantite' => $quantite.($unite ? ' '.(is_array($unites) ? ($unites[$unite] ?? $unite) : $unite) : ''),
            'pu' => $pu->format(false),
            'montant' => $montant->format(false),
        ];
    }

    /**
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    private static function totaux(Money $ht, int $taux, Money $tva, Money $timbre, Money $net, bool $credit = false): array
    {
        return [
            [__('factures.doc.total_ht'), $ht->format(), false],
            [__('factures.doc.tva', ['taux' => Percent::format($taux)]), $tva->format(), false],
            [__('factures.doc.total_ttc'), $ht->plus($tva)->format(), false],
            [__('factures.doc.timbre'), $timbre->format(), false],
            [$credit ? __('factures.doc.net_credit') : __('factures.doc.net'), $net->format(), true],
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private static function centreActuel(): array
    {
        $c = Centre::current();

        return ['nom' => $c->nom, 'adresse' => $c->adresse, 'telephone' => $c->telephone, 'email' => $c->email, 'matricule_fiscal' => $c->matricule_fiscal];
    }
}
