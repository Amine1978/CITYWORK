<?php

namespace App\Services\Tej;

use App\Models\Depense;
use App\Models\DepensePaiement;
use App\Models\Fournisseur;
use App\Services\ElFatoora\Identifiant;
use App\Support\Money;
use App\Support\RetenueSource;
use App\Support\Tej;
use Carbon\CarbonImmutable;

/**
 * Certificat de retenue à la source tel qu'il est déclaré sur TEJ : bénéficiaire, une opération
 * par taux de TVA, et ce qui empêche encore de le déclarer.
 */
final class CertificatTej
{
    /** Bénéficiaire incomplet : à corriger sur la fiche du fournisseur. */
    public const FOURNISSEUR = ['identifiant', 'personne', 'naissance', 'adresse', 'email', 'telephone'];

    /**
     * @param  list<string>  $problemes  clés de tej.problemes : bloquent le fichier
     * @param  list<string>  $remarques  clés de tej.remarques : à vérifier
     * @param  list<array{ht: Money, taux_tva: int, tva: Money, ttc: Money, rs: Money, taxe: Money, net: Money}>  $operations
     */
    private function __construct(
        public readonly DepensePaiement $paiement,
        public readonly ?Identifiant $identifiant,
        public readonly ?string $personne,
        public readonly array $operations,
        public readonly array $problemes,
        public readonly array $remarques,
    ) {}

    public static function pour(DepensePaiement $p): self
    {
        $f = $p->depense->fournisseur;
        $id = self::identifiant($f?->matricule_fiscal);
        $personne = $f === null ? null : self::personne($f->matricule_fiscal, $f->personne);
        $code = $p->rs_code;
        $legal = Tej::taux($code);
        $horsFichier = $code === Tej::HORS_FICHIER;
        $tva = $p->rs_base === RetenueSource::TVA;

        $problemes = $horsFichier ? [] : array_keys(array_filter([
            'code' => $legal === null,
            'base' => $legal !== null && $legal['base'] !== $p->rs_base,
            'taux_tva' => $tva && $p->rs_taux !== 2500,
            'identifiant' => $id === null,
            'personne' => $id !== null && $personne === null,
            'naissance' => $id?->type === Identifiant::CIN && $f?->date_naissance === null,
            'adresse' => Tej::texte($f?->adresse) === '',
            'email' => preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', (string) $f?->email) !== 1,
            'telephone' => Tej::texte($f?->telephone) === '',
            'nom' => Tej::texte($f?->nom) === '',
        ]));
        $remarques = array_keys(array_filter([
            'taux' => $legal !== null && $legal['base'] === $p->rs_base && $legal['taux'] !== $p->rs_taux,
            'seuil' => str_starts_with((string) $code, 'RS7_') && $p->depense->total_ht->plus($p->depense->tva)->millimes < (int) config('tej.seuil_achats'),
        ]));

        return new self($p, $id, $personne, self::operations($p->depense, $p), $problemes, $remarques);
    }

    /** TEJ accepte un matricule (7 chiffres et la clé) ou une CIN pour un résident. */
    private static function identifiant(?string $valeur): ?Identifiant
    {
        $id = Identifiant::client($valeur);

        return $id?->type === Identifiant::CARTE_SEJOUR ? null : $id;
    }

    /**
     * Personne morale (PM) ou physique (PP) : choisie sur la fiche, sinon lue dans le matricule
     * complet (M : morale ; C et P : physique) ; une CIN désigne une personne physique.
     */
    public static function personne(?string $matricule, ?string $choisie): ?string
    {
        $id = Identifiant::client($matricule);
        if ($id?->estPersonnePhysique()) {
            return 'PP';
        }
        if (in_array($choisie, ['PM', 'PP'], true)) {
            return $choisie;
        }

        return match ($id !== null ? substr($id->valeur, 9, 1) : '') {
            'M' => 'PM', 'C', 'P' => 'PP', default => null,
        };
    }

    /**
     * Une opération par taux de TVA. La retenue enregistrée est répartie au millime : l'écart
     * d'arrondi va sur la plus grosse ligne. Le timbre n'entre pas dans la déclaration.
     *
     * @return list<array{ht: Money, taux_tva: int, tva: Money, ttc: Money, rs: Money, taxe: Money, net: Money}>
     */
    private static function operations(Depense $d, DepensePaiement $p): array
    {
        $tva = $p->rs_base === RetenueSource::TVA;
        $lignes = array_values(array_filter($d->ventilation(), fn (array $l) => ! $l['ht']->plus($l['tva'])->isZero()));
        $retenues = array_map(fn (array $l) => ($tva ? $l['tva'] : $l['ht']->plus($l['tva']))->percent((int) $p->rs_taux)->millimes, $lignes);
        if ($retenues !== []) {
            $retenues[(int) array_search(max($retenues), $retenues, true)] += $p->montant->millimes - array_sum($retenues);
        }

        return array_map(function (array $l, int $retenue) use ($tva) {
            $ttc = $l['ht']->plus($l['tva']);

            return [
                'ht' => $l['ht'], 'tva' => $l['tva'], 'ttc' => $ttc,
                'taux_tva' => $l['taux'] ?? ($l['ht']->isZero() ? 0 : Money::roundHalfUp($l['tva']->millimes * 10000, $l['ht']->millimes)),
                'rs' => Money::ofMillimes($tva ? 0 : $retenue), 'taxe' => Money::ofMillimes($tva ? $retenue : 0),
                'net' => $ttc->minus(Money::ofMillimes($retenue)),
            ];
        }, $lignes, $retenues);
    }

    public function reference(): string
    {
        return $this->paiement->piece();
    }

    public function date(): CarbonImmutable
    {
        return $this->paiement->date;
    }

    public function fournisseur(): ?Fournisseur
    {
        return $this->paiement->depense->fournisseur;
    }

    public function dansFichier(): bool
    {
        return $this->paiement->rs_code !== Tej::HORS_FICHIER;
    }

    /** @param  'ht'|'tva'|'ttc'|'rs'|'taxe'|'net'  $cle */
    public function total(string $cle): Money
    {
        return Money::ofMillimes((int) array_sum(array_map(fn (array $o) => $o[$cle]->millimes, $this->operations)));
    }

    /**
     * Change si le certificat doit être rectifié : identité, date, nature, taux ou montants. Un
     * nouveau téléphone ou une nouvelle adresse ne demande pas de rectificative.
     */
    public function empreinte(): string
    {
        return hash('sha256', (string) json_encode([
            substr((string) $this->identifiant?->valeur, 0, 8), $this->personne, Tej::texte($this->fournisseur()?->nom),
            $this->date()->toDateString(), $this->paiement->depense->date->year, $this->paiement->rs_code, $this->paiement->rs_taux, $this->paiement->rs_base,
            array_map(fn (array $o) => [$o['ht']->millimes, $o['taux_tva'], $o['tva']->millimes, $o['rs']->millimes, $o['taxe']->millimes], $this->operations),
        ]));
    }
}
