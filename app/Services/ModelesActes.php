<?php

namespace App\Services;

use App\Enums\TypeActe;
use App\Models\ModeleActe;
use App\Models\User;
use App\Support\Gabarit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Modèles de documents modifiables (contrat de domiciliation, contrat de location, attestation,
 * contrat de résiliation).
 *
 * Chaque enregistrement crée une version ; la dernière est en vigueur. Sans version, le texte
 * d'origine ci-dessous s'applique (version 0). Les contrats envoyés pour signature gardent le
 * texte de leur époque (instantané de l'acte).
 *
 * @phpstan-type Article array{titre: string, texte: string}
 * @phpstan-type Contenu array{titre: string, articles?: list<Article>, texte?: string}
 */
class ModelesActes
{
    public const MAX_ARTICLES = 30;

    public const MAX_TEXTE = 6000;

    /**
     * @return array{version: int, contenu: Contenu}
     */
    public function enVigueur(TypeActe $type): array
    {
        $derniere = ModeleActe::query()->where('type', $type->value)->orderByDesc('version')->first();

        return $derniere
            ? ['version' => $derniere->version, 'contenu' => $derniere->contenu]
            : ['version' => 0, 'contenu' => self::origine($type)];
    }

    /**
     * @return Collection<int, ModeleActe>
     */
    public function versions(TypeActe $type, int $limite = 30): Collection
    {
        return ModeleActe::query()->with('auteur:id,name')->where('type', $type->value)
            ->orderByDesc('version')->limit($limite)->get();
    }

    /**
     * Erreurs par emplacement (titre, articles.N.titre, articles.N.texte, texte).
     *
     * @param  array<string, mixed>  $contenu
     * @return array<string, list<string>>
     */
    public function erreurs(TypeActe $type, array $contenu): array
    {
        $champs = $type->champs();
        $erreurs = [];
        $verifier = function (string $cle, mixed $valeur, int $max) use (&$erreurs, $champs) {
            $texte = is_string($valeur) ? trim($valeur) : '';
            $liste = $texte === '' ? [__('modeles.errors.required')] : [];
            if (mb_strlen($texte) > $max) {
                $liste[] = __('modeles.errors.too_long', ['max' => $max]);
            }
            $liste = [...$liste, ...Gabarit::erreurs($texte, $champs)];
            if ($liste !== []) {
                $erreurs[$cle] = $liste;
            }
        };

        $verifier('titre', $contenu['titre'] ?? null, 150);
        if ($type->aDesArticles()) {
            $articles = is_array($contenu['articles'] ?? null) ? array_values($contenu['articles']) : [];
            if ($articles === []) {
                $erreurs['articles'] = [__('modeles.errors.no_article')];
            }
            if (count($articles) > self::MAX_ARTICLES) {
                $erreurs['articles'] = [__('modeles.errors.too_many', ['max' => self::MAX_ARTICLES])];
            }
            foreach ($articles as $i => $article) {
                $verifier("articles.$i.titre", is_array($article) ? ($article['titre'] ?? null) : null, 150);
                $verifier("articles.$i.texte", is_array($article) ? ($article['texte'] ?? null) : null, self::MAX_TEXTE);
            }
        } else {
            $verifier('texte', $contenu['texte'] ?? null, self::MAX_TEXTE);
        }

        return $erreurs;
    }

    /**
     * Enregistre une nouvelle version (contenu déjà validé par erreurs()).
     *
     * @param  array<string, mixed>  $contenu
     */
    public function enregistrer(TypeActe $type, array $contenu, ?string $note = null, ?User $auteur = null): ModeleActe
    {
        if ($this->erreurs($type, $contenu) !== []) {
            throw new \InvalidArgumentException(__('modeles.errors.invalid'));
        }

        $propre = ['titre' => trim((string) $contenu['titre'])];
        if ($type->aDesArticles()) {
            $propre['articles'] = array_map(fn (array $a) => [
                'titre' => trim((string) $a['titre']),
                'texte' => self::nettoyer((string) $a['texte']),
            ], array_values($contenu['articles']));
        } else {
            $propre['texte'] = self::nettoyer((string) $contenu['texte']);
        }

        $modele = DB::transaction(function () use ($type, $propre, $note, $auteur) {
            $version = (int) ModeleActe::query()->where('type', $type->value)->lockForUpdate()->max('version') + 1;

            return ModeleActe::query()->create([
                'type' => $type,
                'version' => $version,
                'contenu' => $propre,
                'note' => filled($note) ? mb_substr(trim((string) $note), 0, 190) : null,
                'auteur_id' => $auteur?->id,
            ]);
        });

        activity('parametres')->performedOn($modele)->causedBy($auteur)
            ->withProperties(['type' => $type->value, 'version' => $modele->version, 'note' => $modele->note])
            ->log('Modèle de document enregistré');

        return $modele;
    }

    /**
     * Remet en vigueur une ancienne version (copie dans une nouvelle version).
     */
    public function restaurer(ModeleActe $ancienne, ?User $auteur = null): ModeleActe
    {
        return $this->enregistrer($ancienne->type, $ancienne->contenu, __('modeles.restored_note', ['version' => $ancienne->version]), $auteur);
    }

    /**
     * Revient au texte d'origine (nouvelle version identique à la version 0).
     */
    public function revenirAOrigine(TypeActe $type, ?User $auteur = null): ModeleActe
    {
        return $this->enregistrer($type, self::origine($type), __('modeles.origin_note'), $auteur);
    }

    private static function nettoyer(string $texte): string
    {
        $texte = str_replace(["\r\n", "\r"], "\n", $texte);
        $texte = (string) preg_replace('/[ \t]+\n/u', "\n", $texte);

        return trim((string) preg_replace("/\n{3,}/u", "\n\n", $texte));
    }

    /**
     * Texte d'origine (à faire valider par un juriste).
     *
     * @return Contenu
     */
    public static function origine(TypeActe $type): array
    {
        return match ($type) {
            TypeActe::Attestation => [
                'titre' => 'Attestation de domiciliation',
                'texte' => "Je soussigné(e)[si representant], {representant},[/si] agissant en qualité de représentant légal de **{centre}**[si centre_matricule], matricule fiscal {centre_matricule}[/si], dont le siège est situé {centre_adresse},\n\n"
                    ."atteste que la société **{client}**[si client_identifiant], MF / CIN {client_identifiant}[/si], {domiciliee} à l’adresse ci-dessus, en vertu d’un {nature_contrat} (formule « {formule} ») conclu pour la période du **{du}** au **{au}**.\n\n"
                    .'La présente attestation est délivrée à l’intéressée, à sa demande, pour servir et valoir ce que de droit.',
            ],
            TypeActe::Resiliation => [
                'titre' => 'Contrat de résiliation',
                'articles' => [
                    ['titre' => 'Objet', 'texte' => 'Les parties constatent la résiliation du {nature_contrat} conclu entre elles (formule « {formule} », {reference}) pour la période du {du} au {fin_initiale}[si bureau], portant sur le bureau « {bureau} »[/si].'],
                    ['titre' => 'Initiative et date d’effet', 'texte' => 'La résiliation intervient à l’initiative {initiative}, à la suite de la demande du {date_demande}[si motif] (motif : {motif})[/si]. Elle prend effet le **{date_sortie}** : à cette date, le contrat cesse de produire ses effets pour l’avenir.'],
                    ['titre' => 'Préavis', 'texte' => 'Le préavis de {preavis_mois} mois prévu au contrat a été respecté ou, à défaut, les parties conviennent d’y renoncer d’un commun accord pour retenir la date d’effet ci-dessus.'],
                    ['titre' => 'Obligations de sortie', 'texte' => '[si domiciliation]Le Client s’engage à transférer son siège social hors de l’adresse du Centre et à en justifier auprès du Centre par la production des formalités modificatives, dans les délais légaux. À compter de la date d’effet, il cesse de faire usage de l’adresse du Centre sur l’ensemble de ses documents. Le courrier reçu après cette date est tenu à sa disposition pendant un mois, puis retourné à l’expéditeur.[sinon]Le Client s’engage à libérer l’espace mis à sa disposition[si bureau] (bureau « {bureau} »)[/si] au plus tard à la date d’effet, à le restituer en bon état et à remettre au Centre les clés, badges et équipements confiés.[/si]'],
                    ['titre' => 'Sommes dues', 'texte' => 'Les redevances restent dues jusqu’à la date d’effet. La présente résiliation ne dispense aucune des parties du règlement des sommes restant dues au titre de la période antérieure.'],
                    self::articleLitiges(),
                ],
            ],
            TypeActe::Avenant => [
                'titre' => 'Avenant n° {numero} au {nature_contrat}',
                'articles' => [
                    ['titre' => 'Objet', 'texte' => 'Le présent avenant modifie le {nature_contrat} conclu entre les parties pour la période débutant le {du} ({reference}), selon la formule « {formule} »[si bureau], portant sur le bureau « {bureau} »[/si]. Il prend effet le **{date_effet}**.'],
                    ['titre' => 'Modifications', 'texte' => "À compter du {date_effet}, les conditions du contrat sont modifiées comme suit :\n\n"
                        ."[si nouvelle_formule]- la formule « {ancienne_formule} » est remplacée par la formule « {nouvelle_formule} » ;[/si]\n"
                        ."[si nouveau_prix_ht]- la redevance mensuelle passe de {ancien_prix_ht} à **{nouveau_prix_ht}** hors taxes, soit {nouveau_prix_ttc} toutes taxes comprises (TVA {taux_tva}) ;[/si]\n"
                        ."[si prix_formule]- la redevance mensuelle devient celle de la nouvelle formule ;[/si]\n"
                        ."[si nouveau_bureau]- le bureau attribué au Client est désormais : {nouveau_bureau} (précédemment : {ancien_bureau}) ;[/si]\n"
                        ."[si services]- les services suivants sont fournis et facturés chaque mois avec la redevance : {services} ;[/si]\n"
                        ."[si sans_services]- les services mensuels prévus jusqu’alors ne sont plus fournis ;[/si]\n"
                        .'[si nouvelle_fin]- le contrat prend fin le **{nouvelle_fin}** au lieu du {ancienne_fin} ;[/si]'],
                    ['titre' => 'Facturation', 'texte' => 'Les nouvelles conditions s’appliquent aux redevances dues à compter du {date_effet}.[si prorata] Le mois de la date d’effet est facturé au prorata des jours, selon les conditions antérieures jusqu’à la veille et les nouvelles conditions ensuite.[/si] Les factures déjà émises ne sont pas modifiées ; les éventuelles régularisations font l’objet d’une facture complémentaire ou d’un avoir. Chaque facture reste payable dans un délai de {echeance_jours} jours et supporte le droit de timbre en vigueur ({timbre}).'],
                    ['titre' => 'Autres dispositions', 'texte' => "[si clause]{clause}\n\n[/si]Toutes les autres clauses et conditions du contrat demeurent inchangées et continuent de s’appliquer. Le présent avenant fait partie intégrante du contrat."],
                    self::articleLitiges(),
                ],
            ],
            TypeActe::ContratDomiciliation => [
                'titre' => 'Contrat de domiciliation d’entreprise',
                'articles' => [
                    ['titre' => 'Objet', 'texte' => 'Le Centre met à la disposition du Client, qui l’accepte, son adresse sise {centre_adresse}, afin que le Client y établisse son siège social. Le service comprend la réception et la conservation du courrier adressé au Client, ainsi que sa mise à disposition à l’accueil du Centre.'],
                    self::articleDuree(),
                    self::articlePrix(),
                    self::articlePaiement(),
                    ['titre' => 'Obligations du Centre', 'texte' => 'Le Centre s’engage à permettre au Client d’utiliser son adresse comme siège social pendant toute la durée du contrat, à réceptionner et conserver son courrier avec diligence, à l’informer des envois reçus et à garder confidentielles les informations dont il a connaissance.'],
                    ['titre' => 'Obligations du Client', 'texte' => 'Le Client s’engage à payer la redevance aux échéances convenues, à informer le Centre de toute modification de sa situation juridique (dénomination, représentant légal, activité), à retirer régulièrement son courrier et, à la fin du contrat, à transférer son siège social et à en justifier auprès du Centre.'],
                    self::articleResiliation(),
                    self::articleLitiges(),
                ],
            ],
            TypeActe::ContratLocation => [
                'titre' => 'Contrat de location d’espace de travail',
                'articles' => [
                    ['titre' => 'Objet', 'texte' => '[si bureau]Le Centre met à la disposition du Client, qui l’accepte, le bureau « {bureau} », situé dans ses locaux sis {centre_adresse}, selon la formule « {formule} ». Le bureau est attribué au Client pour toute la durée du contrat.[sinon]Le Centre met à la disposition du Client, qui l’accepte, un espace de travail dans ses locaux sis {centre_adresse}, selon la formule « {formule} ». Aucun bureau n’est attribué de façon permanente.[/si]'],
                    self::articleDuree(),
                    self::articlePrix(),
                    self::articlePaiement(),
                    ['titre' => 'Obligations du Centre', 'texte' => 'Le Centre s’engage à assurer au Client l’accès paisible à l’espace mis à disposition aux horaires d’ouverture[si horaires] ({horaires})[/si], à maintenir les locaux en bon état de propreté et de fonctionnement, et à fournir les services communs prévus par la formule (accueil, connexion Internet, espaces partagés).'],
                    ['titre' => 'Obligations du Client', 'texte' => 'Le Client s’engage à payer la redevance aux échéances convenues, à utiliser l’espace conformément à sa destination et au règlement intérieur du Centre, à ne pas céder ni sous-louer tout ou partie des droits qu’il tient du présent contrat, et à restituer l’espace en bon état à la fin du contrat.'],
                    self::articleResiliation(),
                    self::articleLitiges(),
                ],
            ],
        };
    }

    /** @return Article */
    private static function articleDuree(): array
    {
        return ['titre' => 'Durée', 'texte' => 'Le présent contrat est conclu pour une durée de {duree_mois} mois, du {du} au {au} inclus. Il peut être renouvelé par la signature d’un nouveau contrat portant sur la période suivante.'];
    }

    /** @return Article */
    private static function articlePrix(): array
    {
        return ['titre' => 'Prix et majoration', 'texte' => "En contrepartie des prestations, le Client verse au Centre une redevance mensuelle de {prix_ht} hors taxes, majorée de la TVA au taux de {taux_tva}, soit {prix_ttc} toutes taxes comprises. Le droit de timbre en vigueur ({timbre}) s’ajoute à chaque facture.\n\n"
            .'[si majoration]En cas de renouvellement, la redevance est majorée de {majoration} par an. Cette majoration est cumulative d’une année sur l’autre et ne s’applique pas aux factures déjà émises.[sinon]En cas de renouvellement, la redevance applicable est celle prévue au nouveau contrat.[/si]'];
    }

    /** @return Article */
    private static function articlePaiement(): array
    {
        return ['titre' => 'Paiement', 'texte' => 'La redevance est facturée chaque mois. Chaque facture est payable dans un délai de {echeance_jours} jours à compter de sa date d’émission, en espèces, par chèque, par virement bancaire, par carte bancaire ou par traite. Tout retard de paiement donne lieu à des relances et peut entraîner la suspension des services après un dernier avis resté sans effet.'];
    }

    /** @return Article */
    private static function articleResiliation(): array
    {
        return ['titre' => 'Résiliation', 'texte' => 'Chacune des parties peut résilier le présent contrat par écrit, moyennant un préavis de {preavis_mois} mois. En cas de manquement grave de l’une des parties, notamment le défaut de paiement, le contrat peut être résilié de plein droit huit jours après une mise en demeure restée sans effet.'];
    }

    /** @return Article */
    private static function articleLitiges(): array
    {
        return ['titre' => 'Litiges', 'texte' => 'Le présent contrat est soumis au droit tunisien. Les parties s’efforceront de régler à l’amiable tout différend relatif à son interprétation ou à son exécution ; à défaut, le litige sera porté devant les tribunaux de {ville}, seuls compétents.'];
    }
}
