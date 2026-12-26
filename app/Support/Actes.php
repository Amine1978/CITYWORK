<?php

namespace App\Support;

use App\Enums\StatutContrat;
use App\Enums\TypeActe;
use App\Models\Avenant;
use App\Models\Centre;
use App\Models\Contrat;
use App\Services\ModelesActes;
use Carbon\CarbonImmutable;

/**
 * Données des actes liés à un contrat (contrat et attestation de domiciliation), pour les vues
 * resources/views/documents/actes/*.blade.php. Le texte vient du modèle en vigueur
 * (Paramètres → Modèles de documents), rendu ici avec les données du contrat : l'acte est
 * ainsi un instantané complet (texte compris), conservé tel quel pour la signature.
 *
 * @phpstan-import-type Contenu from ModelesActes
 *
 * @phpstan-type Acte array{avenant?: array<string, string|int|null>, type: string, domiciliation: bool, title: string, reference: string, ville: string, fait_le: string, termine: bool, centre: array<string, string>, client: array<string, string>, formule: string, bureau: string|null, du: string, au: string, duree_mois: int, prix_ht: string, prix_ttc: string, taux_tva: string, timbre: string, majoration: string|null, echeance_jours: int, preavis_mois: int, horaires: string, resiliation?: array{date_demande: string, date_sortie: string, fin_initiale: string, par_client: bool, motif: string}, modele?: array{type: string, version: int}, articles?: list<array{titre: string, html: string}>, corps?: string}
 */
final class Actes
{
    /**
     * @param  Contenu|null  $contenu  modèle à appliquer (aperçu) ; par défaut, celui en vigueur
     * @return Acte
     */
    public static function contrat(Contrat $contrat, ?array $contenu = null): array
    {
        return self::completer(self::donnees($contrat, 'contrat', $contrat->date_debut), $contenu);
    }

    /**
     * @param  Contenu|null  $contenu  modèle à appliquer (aperçu) ; par défaut, celui en vigueur
     * @return Acte
     */
    public static function attestation(Contrat $contrat, ?CarbonImmutable $le = null, ?array $contenu = null): array
    {
        $acte = self::donnees($contrat, 'attestation', $le ?? CarbonImmutable::today());
        // Contrat modifié par avenant(s) : période complète, du début d'origine à la fin de la dernière période.
        if ($contrat->issu_avenant_id !== null || $contrat->statut === StatutContrat::Modifie) {
            $acte['du'] = Fmt::date($contrat->origine()->date_debut);
            $fin = $contrat->finDeChaine();
            $acte['au'] = Fmt::date($fin);
            $acte['termine'] = $fin->lessThan(($le ?? CarbonImmutable::today())->startOfDay());
        }

        return self::completer($acte, $contenu);
    }

    /**
     * Contrat de résiliation d'un contrat résilié (daté du jour de la résiliation). Pour l'aperçu
     * d'un modèle sur un contrat non résilié, les dates de résiliation sont simulées.
     *
     * @param  Contenu|null  $contenu  modèle à appliquer (aperçu) ; par défaut, celui en vigueur
     * @return Acte
     */
    public static function resiliation(Contrat $contrat, ?array $contenu = null): array
    {
        $today = CarbonImmutable::today();
        $acte = self::donnees($contrat, 'resiliation', $contrat->resilie_le ?? $today);
        $finInitiale = $contrat->date_fin_initiale ?? $contrat->date_fin;

        $acte['du'] = Fmt::date($contrat->date_debut);
        $acte['au'] = Fmt::date($finInitiale);
        $acte['resiliation'] = [
            'date_demande' => Fmt::date($contrat->resiliation_demandee_le ?? $contrat->resilie_le ?? $today),
            'date_sortie' => Fmt::date($contrat->date_fin),
            'fin_initiale' => Fmt::date($finInitiale),
            'par_client' => $contrat->resiliation_par_client,
            'motif' => (string) ($contrat->resiliation_motif ?? ''),
        ];

        return self::completer($acte, $contenu);
    }

    /**
     * Avenant à un contrat : conditions avant (contrat modifié) et après (champs de l'avenant).
     * La référence et la date de début sont celles du contrat d'origine de la chaîne d'avenants.
     *
     * @param  Contenu|null  $contenu  modèle à appliquer (aperçu) ; par défaut, celui en vigueur
     * @return Acte
     */
    public static function avenant(Avenant $avenant, ?array $contenu = null): array
    {
        $avenant->loadMissing(['contrat.client', 'contrat.formule', 'contrat.bureau', 'formule', 'bureau']);
        $contrat = $avenant->contrat;
        $origine = $contrat->origine();
        $acte = self::donnees($contrat, 'avenant', $avenant->created_at->startOfDay());
        $a = $avenant->avant;
        $taux = (int) config('citywork.tva_basis_points');

        // Le contrat est déjà modifié une fois l'avenant appliqué sur place : on lit l'instantané « avant ».
        $acte['formule'] = $a['formule'];
        $acte['bureau'] = $a['bureau'];
        $acte['prix_ht'] = Money::ofMillimes($a['prix'])->format();
        $acte['du'] = Fmt::date($origine->date_debut);
        $acte['au'] = Fmt::date($a['date_fin']);
        $acte['reference'] = __('actes.reference', ['compte' => $contrat->client->compte_comptable, 'date' => $origine->date_debut->format('Ymd')]);

        $nouveauPrix = $avenant->change_prix ? $avenant->prix_mensuel : null;
        $acte['avenant'] = [
            'numero' => $avenant->numero,
            'date_effet' => Fmt::date($avenant->date_effet),
            'ancienne_formule' => $a['formule'],
            'nouvelle_formule' => $avenant->changeFormule() ? $avenant->nouvelleFormule()?->nom : null,
            'ancien_prix_ht' => Money::ofMillimes($a['prix'])->format(),
            'nouveau_prix_ht' => $nouveauPrix?->format(),
            'nouveau_prix_ttc' => $nouveauPrix?->plus($nouveauPrix->percent($taux))->format(),
            'prix_formule' => ($avenant->change_prix && $nouveauPrix === null) || (! $avenant->change_prix && $avenant->changeFormule()) ? 'oui' : null,
            'ancien_bureau' => $a['bureau'] ?? __('avenants.aucun_bureau'),
            'nouveau_bureau' => $avenant->change_bureau ? (($b = $avenant->nouveauBureau()) !== null ? '« '.$b->intitule.' »' : __('avenants.aucun_bureau')) : null,
            'ancienne_fin' => Fmt::date($a['date_fin']),
            'nouvelle_fin' => $avenant->changeDateFin() ? Fmt::date($avenant->date_fin) : null,
            'services' => $avenant->changeServices() && $avenant->services !== [] ? Avenant::listeServices($avenant->services) : null,
            'sans_services' => $avenant->changeServices() && $avenant->services === [] ? 'oui' : null,
            'clause' => filled($avenant->clause) ? trim((string) $avenant->clause) : null,
            'prorata' => $avenant->date_effet->day !== 1 && $avenant->changeConditions() ? 'oui' : null,
        ];

        return self::completer($acte, $contenu);
    }

    /**
     * Modèle applicable à un acte : domiciliation, location, attestation ou résiliation.
     *
     * @param  array{type: string, domiciliation: bool}  $acte
     */
    public static function typeModele(array $acte): TypeActe
    {
        return match (true) {
            $acte['type'] === 'attestation' => TypeActe::Attestation,
            $acte['type'] === 'resiliation' => TypeActe::Resiliation,
            $acte['type'] === 'avenant' => TypeActe::Avenant,
            $acte['domiciliation'] => TypeActe::ContratDomiciliation,
            default => TypeActe::ContratLocation,
        };
    }

    /**
     * Ajoute le texte rendu (titre, articles ou corps) : modèle en vigueur, ou contenu fourni
     * (aperçu d'un modèle en cours de modification). Sans effet sur un acte déjà complet.
     *
     * @param  Acte  $acte
     * @param  Contenu|null  $contenu
     * @return Acte
     */
    public static function completer(array $acte, ?array $contenu = null): array
    {
        if ($contenu === null && isset($acte['modele'])) {
            return $acte;
        }
        $type = self::typeModele($acte);
        if ($contenu === null) {
            ['version' => $version, 'contenu' => $contenu] = app(ModelesActes::class)->enVigueur($type);
        } else {
            $version = -1; // aperçu, non enregistré
        }
        $valeurs = self::valeurs($acte);

        $acte['modele'] = ['type' => $type->value, 'version' => $version];
        $acte['title'] = Gabarit::texte((string) $contenu['titre'], $valeurs);
        if ($type->aDesArticles()) {
            $acte['articles'] = array_map(fn (array $a) => [
                'titre' => Gabarit::texte((string) $a['titre'], $valeurs),
                'html' => Gabarit::html((string) $a['texte'], $valeurs),
            ], $contenu['articles'] ?? []);
        } else {
            $acte['corps'] = Gabarit::html((string) ($contenu['texte'] ?? ''), $valeurs);
        }

        return $acte;
    }

    /**
     * Valeurs des champs {…} des modèles (voir TypeActe::champs()).
     *
     * @param  Acte  $acte
     * @return array<string, string|int|null>
     */
    public static function valeurs(array $acte): array
    {
        $c = $acte['centre'];
        $cl = $acte['client'];

        return [
            'centre' => $c['nom'],
            'centre_adresse' => $c['adresse'],
            'centre_matricule' => $c['matricule_fiscal'],
            'representant' => $c['representant'],
            'client' => $cl['raison_sociale'],
            'client_identifiant' => $cl['identifiant_fiscal'],
            'client_adresse' => $cl['adresse'],
            'client_contact' => $cl['contact'],
            'formule' => $acte['formule'],
            'bureau' => $acte['bureau'],
            'du' => $acte['du'],
            'au' => $acte['au'],
            'duree_mois' => $acte['duree_mois'],
            'prix_ht' => $acte['prix_ht'],
            'prix_ttc' => $acte['prix_ttc'],
            'taux_tva' => $acte['taux_tva'],
            'timbre' => $acte['timbre'],
            'majoration' => $acte['majoration'],
            'echeance_jours' => $acte['echeance_jours'],
            'preavis_mois' => $acte['preavis_mois'],
            'horaires' => $acte['horaires'],
            'ville' => $acte['ville'],
            'fait_le' => $acte['fait_le'],
            'reference' => $acte['reference'],
            'domiciliee' => $acte['termine'] ? 'a été domiciliée' : 'est domiciliée',
            'nature_contrat' => $acte['domiciliation'] ? 'contrat de domiciliation' : 'contrat de location d’espace de travail',
            'domiciliation' => $acte['domiciliation'] ? 'oui' : null,
            'date_demande' => $acte['resiliation']['date_demande'] ?? null,
            'date_sortie' => $acte['resiliation']['date_sortie'] ?? null,
            'fin_initiale' => $acte['resiliation']['fin_initiale'] ?? $acte['au'],
            'initiative' => isset($acte['resiliation']) ? ($acte['resiliation']['par_client'] ? 'du Client' : 'du Centre') : null,
            'motif' => ($acte['resiliation']['motif'] ?? '') ?: null,
        ] + ($acte['avenant'] ?? []);
    }

    /**
     * Avenant-411001-2027-03-01-n2 (date du contrat d'origine, numéro de l'avenant).
     */
    public static function nomFichierAvenant(Avenant $avenant): string
    {
        $avenant->loadMissing('contrat.client');

        return 'Avenant-'.$avenant->contrat->client->compte_comptable.'-'.$avenant->contrat->origine()->date_debut->format('Y-m-d').'-n'.$avenant->numero;
    }

    /**
     * Nom de fichier sans extension : Contrat-411001-2026-10-01, Attestation-domiciliation-411001-2026-12-22,
     * Resiliation-411001-2027-03-31 (date de sortie).
     */
    public static function nomFichier(Contrat $contrat, string $type, ?CarbonImmutable $le = null): string
    {
        $compte = $contrat->client->compte_comptable;

        return match ($type) {
            'attestation' => 'Attestation-domiciliation-'.$compte.'-'.($le ?? CarbonImmutable::today())->format('Y-m-d'),
            'resiliation' => 'Resiliation-'.$compte.'-'.$contrat->date_fin->format('Y-m-d'),
            default => 'Contrat-'.$compte.'-'.$contrat->date_debut->format('Y-m-d'),
        };
    }

    /**
     * Acte d'un contrat selon son type de document (contrat, attestation, resiliation).
     *
     * @return Acte
     */
    public static function pour(Contrat $contrat, string $type): array
    {
        return match ($type) {
            'attestation' => self::attestation($contrat),
            'resiliation' => self::resiliation($contrat),
            default => self::contrat($contrat),
        };
    }

    /**
     * @return Acte
     */
    private static function donnees(Contrat $contrat, string $type, CarbonImmutable $faitLe): array
    {
        $contrat->loadMissing(['client', 'formule', 'bureau']);
        $centre = Centre::current();
        $client = $contrat->client;
        $formule = $contrat->formule;
        $domiciliation = $formule->estDomiciliation();

        $prix = $contrat->prixMensuelEffectif();
        $taux = (int) config('citywork.tva_basis_points');

        return [
            'type' => $type,
            'domiciliation' => $domiciliation,
            'title' => match (true) { // remplacé par le titre du modèle
                $type === 'attestation' => __('actes.attestation.title'),
                $type === 'resiliation' => __('actes.resiliation.title'),
                $type === 'avenant' => __('avenants.title'),
                $domiciliation => __('actes.contrat.title_domiciliation'),
                default => __('actes.contrat.title_location'),
            },
            'reference' => __('actes.reference', ['compte' => $client->compte_comptable, 'date' => $contrat->date_debut->format('Ymd')]),
            'ville' => (string) config('citywork.ville'),
            'fait_le' => Fmt::date($faitLe),
            'termine' => $contrat->date_fin->lessThan($faitLe->startOfDay()),
            'centre' => [
                'nom' => (string) $centre->nom,
                'representant' => (string) ($centre->representant_legal ?? ''),
                'matricule_fiscal' => (string) ($centre->matricule_fiscal ?? ''),
                'adresse' => (string) ($centre->adresse ?? ''),
                'telephone' => (string) ($centre->telephone ?? ''),
                'email' => (string) ($centre->email ?? ''),
            ],
            'client' => [
                'raison_sociale' => (string) $client->raison_sociale,
                'contact' => (string) ($client->contact ?? ''),
                'identifiant_fiscal' => (string) ($client->identifiant_fiscal ?? ''),
                'adresse' => (string) ($client->adresse ?? ''),
                'telephone' => (string) ($client->telephone ?? ''),
                'email' => (string) ($client->email ?? ''),
                'compte' => (string) $client->compte_comptable,
            ],
            'formule' => $formule->nom,
            'bureau' => $contrat->bureau?->intitule,
            'du' => Fmt::date($contrat->date_debut),
            'au' => Fmt::date($contrat->date_fin),
            'duree_mois' => max(1, (int) $contrat->date_debut->diffInMonths($contrat->date_fin->addDay())),
            'prix_ht' => $prix->format(),
            'prix_ttc' => $prix->plus($prix->percent($taux))->format(),
            'taux_tva' => Percent::format($taux),
            'timbre' => Money::ofMillimes((int) config('citywork.timbre_millimes'))->format(),
            'majoration' => $formule->majoration > 0 ? $formule->majorationLabel() : null,
            'echeance_jours' => (int) config('citywork.echeance_jours'),
            'preavis_mois' => (int) config('citywork.preavis_mois'),
            'horaires' => (string) ($centre->horaires ?? ''),
        ];
    }
}
