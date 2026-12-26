<?php

namespace App\Services\Tej;

use App\Models\DeclarationTej;
use App\Models\DepensePaiement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Déclarations mensuelles des retenues à la source, par mois de paiement. Le premier fichier
 * déposé est l'initial (acte 0) ; ensuite, seules les différences sont déclarées (acte 1).
 */
final class DeclarationsTej
{
    public function __construct(private readonly FichierTej $fichier) {}

    /**
     * @return Collection<int, CertificatTej>
     */
    public function certificats(string $mois): Collection
    {
        $du = CarbonImmutable::parse($mois.'-01');

        return DepensePaiement::query()->retenues()->whereBetween('date', [$du->toDateString(), $du->endOfMonth()->toDateString()])
            ->with('depense.fournisseur')->orderBy('date')->orderBy('id')->get()
            ->map(fn (DepensePaiement $p) => CertificatTej::pour($p))->toBase();
    }

    public static function deposee(string $mois): ?DeclarationTej
    {
        return DeclarationTej::query()->where('mois', $mois)->whereNotNull('depose_le')->latest('id')->first();
    }

    public static function preparee(string $mois): ?DeclarationTej
    {
        return DeclarationTej::query()->where('mois', $mois)->whereNull('depose_le')->latest('id')->first();
    }

    /**
     * Ce qui reste à déclarer pour le mois, par rapport au dernier dépôt.
     *
     * @param  Collection<int, CertificatTej>  $certificats
     * @return array{ajouter: list<CertificatTej>, modifier: list<CertificatTej>, annuler: list<string>}
     */
    public function mouvements(Collection $certificats, ?DeclarationTej $deposee): array
    {
        $connus = $deposee->etat ?? [];
        $m = ['ajouter' => [], 'modifier' => [], 'annuler' => []];
        foreach ($certificats->filter(fn (CertificatTej $c) => $c->dansFichier()) as $c) {
            $avant = $connus[$c->reference()] ?? null;
            unset($connus[$c->reference()]);
            if ($avant !== $c->empreinte()) {
                $m[$avant === null ? 'ajouter' : 'modifier'][] = $c;
            }
        }
        $m['annuler'] = array_keys($connus);

        return $m;
    }

    /** Prépare le fichier du mois ; un fichier préparé et pas encore déposé est remplacé. */
    public function preparer(string $mois): DeclarationTej
    {
        if ($mois > CarbonImmutable::today()->format('Y-m')) {
            throw new DomainException(__('tej.errors.futur'));
        }
        if (FichierTej::matricule() === null) {
            throw new DomainException(__('tej.errors.centre'));
        }

        return DB::transaction(function () use ($mois) {
            $deposee = self::deposee($mois);
            $certificats = $this->certificats($mois)->filter(fn (CertificatTej $c) => $c->dansFichier())->values();
            $incomplets = $certificats->filter(fn (CertificatTej $c) => $c->problemes !== [])->count();
            if ($incomplets > 0) {
                throw new DomainException(trans_choice('tej.errors.incomplets', $incomplets, ['count' => $incomplets]));
            }
            $m = $this->mouvements($certificats, $deposee);
            if ($m['ajouter'] === [] && $m['modifier'] === [] && $m['annuler'] === []) {
                throw new DomainException(__($deposee === null ? 'tej.errors.vide' : 'tej.errors.a_jour'));
            }
            $acte = $deposee === null ? 0 : 1;
            $refs = fn (array $liste): array => array_map(fn (CertificatTej $c) => $c->reference(), $liste);

            $declaration = self::preparee($mois) ?? new DeclarationTej(['mois' => $mois]);
            $declaration->fill([
                'acte' => $acte, 'fichier' => FichierTej::nom($mois, $acte), 'xml' => $this->fichier->xml($mois, $acte, $m['ajouter'], $m['modifier'], $m['annuler']),
                'nombre' => $certificats->count(), 'montant' => Money::ofMillimes((int) $certificats->sum(fn (CertificatTej $c) => $c->paiement->montant->millimes)),
                'mouvements' => ['ajouter' => $refs($m['ajouter']), 'modifier' => $refs($m['modifier']), 'annuler' => $m['annuler']],
                'etat' => $certificats->mapWithKeys(fn (CertificatTej $c) => [$c->reference() => $c->empreinte()])->all(), 'cree_par' => auth()->id(),
            ])->save();
            $declaration->touch();

            return $declaration;
        });
    }

    public function marquerDeposee(DeclarationTej $declaration, CarbonImmutable $le): void
    {
        if ($declaration->depose_le !== null) {
            throw new DomainException(__('tej.errors.deja'));
        }
        if ($le->isFuture() || $le->format('Y-m') < $declaration->mois) {
            throw new DomainException(__('tej.errors.date'));
        }
        $declaration->update(['depose_le' => $le]);
    }

    /** Dernier dépôt marqué par erreur : il redevient un fichier à déposer. */
    public function annulerDepot(DeclarationTej $declaration): void
    {
        DB::transaction(function () use ($declaration) {
            if (self::deposee($declaration->mois)?->id !== $declaration->id) {
                throw new DomainException(__('tej.errors.dernier'));
            }
            DeclarationTej::query()->where('mois', $declaration->mois)->whereNull('depose_le')->delete();
            $declaration->update(['depose_le' => null]);
        });
    }

    /** Dernier jour du dépôt : fin du mois qui suit le paiement. */
    public static function echeance(string $mois): CarbonImmutable
    {
        return CarbonImmutable::parse($mois.'-01')->addMonthNoOverflow()->endOfMonth()->startOfDay();
    }
}
