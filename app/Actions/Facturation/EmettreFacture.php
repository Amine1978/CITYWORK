<?php

namespace App\Actions\Facturation;

use App\Enums\Activite;
use App\Enums\ModeleFacture;
use App\Enums\NatureFacture;
use App\Enums\TypeDocument;
use App\Enums\TypeFacture;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Facture;
use App\Models\Formule;
use App\Services\ElFatoora\ElFatoora;
use App\Services\Numerotation;
use App\Support\Money;
use App\Support\Totaux;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Émet une pièce de vente numérotée : lignes, totaux (TVA sur le total HT, timbre),
 * échéance à J+15 et copie des coordonnées du client et du centre. Le numéro est pris
 * dans la même transaction que la pièce : un échec ne laisse aucun trou.
 *
 * Selon le réglage du centre, la pièce est un mémoire de règlement (MR-…), édité plus
 * tard en facture (EditerFacture), ou directement une facture (FA-…).
 */
class EmettreFacture
{
    public function __construct(private readonly Numerotation $numerotation) {}

    /**
     * @param  list<array{designation: string, quantite: int, unite?: string|null, prix_unitaire: Money, formule_id?: int|null}>  $lignes
     * @param  array<string, mixed>  $attributs  contrat_id, devis_id, periode_du, periode_au, mois, mois_actif.
     * @param  bool|null  $memoire  mémoire de règlement ; null : réglage du centre.
     */
    public function handle(Client $client, TypeFacture $type, array $lignes, array $attributs = [], ?bool $memoire = null): Facture
    {
        $memoire ??= Centre::current()->facturationParMemoire();

        return DB::transaction(function () use ($client, $type, $lignes, $attributs, $memoire) {
            $date = CarbonImmutable::today();
            $totaux = Totaux::calculer(array_map(fn (array $l) => $l['prix_unitaire']->times($l['quantite']), $lignes));
            $numero = $this->numerotation->suivant($memoire ? TypeDocument::Memoire : TypeDocument::Facture, $date);

            $facture = Facture::query()->create([
                'numero' => $numero,
                'nature' => $memoire ? NatureFacture::Memoire : NatureFacture::Facture,
                'memoire_numero' => $memoire ? $numero : null,
                'memoire_date' => $memoire ? $date : null,
                'type' => $type,
                'client_id' => $client->id,
                'date' => $date,
                'echeance' => $date->addDays((int) config('citywork.echeance_jours')),
                'modele' => ModeleFacture::parDefaut(),
                'client_snapshot' => self::coordonneesClient($client),
                'centre_snapshot' => self::coordonneesCentre(),
                'cree_par' => auth()->id(),
            ] + $attributs + $totaux->colonnes());

            // Activité de chaque ligne (analyse du chiffre d'affaires), figée à l'émission.
            $formules = Formule::query()->whereIn('id', array_filter(array_column($lignes, 'formule_id')))->get()->keyBy('id');
            foreach ($lignes as $i => $l) {
                $formule = $formules->get($l['formule_id'] ?? 0);
                $facture->lignes()->create([
                    'position' => $i + 1,
                    'designation' => $l['designation'],
                    'activite' => $formule?->activite() ?? Activite::duType($type),
                    'formule_id' => $formule?->id,
                    'quantite' => $l['quantite'],
                    'unite' => $l['unite'] ?? null,
                    'prix_unitaire' => $l['prix_unitaire'],
                    'montant' => $l['prix_unitaire']->times($l['quantite']),
                ]);
            }

            if (! $memoire) {
                app(ElFatoora::class)->planifier($facture); // facture électronique (TTN)
            }

            return $facture;
        });
    }

    /**
     * @return array<string, string|null>
     */
    public static function coordonneesClient(Client $client): array
    {
        return [
            'raison_sociale' => $client->raison_sociale,
            'contact' => $client->contact,
            'identifiant_fiscal' => $client->identifiant_fiscal,
            'compte_comptable' => $client->compte_comptable,
            'adresse' => $client->adresse,
            'telephone' => $client->telephone,
            'email' => $client->email,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public static function coordonneesCentre(): array
    {
        $centre = Centre::current();

        return [
            'nom' => $centre->nom,
            'representant_legal' => $centre->representant_legal,
            'matricule_fiscal' => $centre->matricule_fiscal,
            'adresse' => $centre->adresse,
            'telephone' => $centre->telephone,
            'email' => $centre->email,
        ];
    }
}
