<?php

namespace App\Livewire\Parametres;

use App\Enums\StatutContrat;
use App\Enums\TypeActe;
use App\Livewire\Concerns\Toasts;
use App\Models\Avenant;
use App\Models\Contrat;
use App\Models\ModeleActe;
use App\Services\Avenants;
use App\Services\ModelesActes;
use App\Support\Actes;
use App\Support\DiffTexte;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Modification des modèles de documents (contrats et attestation) : titre, articles avec
 * champs et conditions, aperçu sur un vrai contrat, versions, comparaison et restauration.
 *
 * @phpstan-import-type Contenu from ModelesActes
 *
 * @property-read TypeActe $typeActe
 * @property-read array<string, list<string>> $erreurs
 * @property-read bool $modifie
 * @property-read array{version: int, html: string, identique: bool}|null $comparaison
 * @property-read Collection<int, ModeleActe> $versions
 * @property-read Collection<int, Contrat> $contratsApercu
 * @property-read string|null $apercu
 */
#[Title('Modèles de documents')]
class ModelesDocuments extends Component
{
    use Toasts;

    #[Url(as: 'modele')]
    public string $type = 'contrat_domiciliation';

    /** @var array{titre: string, articles?: list<array{titre: string, texte: string}>, texte?: string} */
    public array $contenu = ['titre' => ''];

    public int $version = 0;

    public string $note = '';

    #[Url(as: 'apercu')]
    public ?int $contratId = null;

    public ?int $comparerId = null;

    public bool $showCompare = false;

    public function mount(): void
    {
        $this->authorize('viewAny', ModeleActe::class);
        $this->type = (TypeActe::tryFrom($this->type) ?? TypeActe::ContratDomiciliation)->value;
        $this->charger();
    }

    public function updatedType(): void
    {
        $this->type = (TypeActe::tryFrom($this->type) ?? TypeActe::ContratDomiciliation)->value;
        $this->contratId = null;
        $this->charger();
    }

    #[Computed]
    public function typeActe(): TypeActe
    {
        return TypeActe::from($this->type);
    }

    private function charger(): void
    {
        ['version' => $this->version, 'contenu' => $contenu] = app(ModelesActes::class)->enVigueur($this->typeActe);
        $this->contenu = $contenu;
        $this->note = '';
        $this->resetErrorBag();
        unset($this->versions, $this->contratsApercu);
    }

    public function ajouterArticle(): void
    {
        if (! $this->typeActe->aDesArticles() || count($this->contenu['articles'] ?? []) >= ModelesActes::MAX_ARTICLES) {
            return;
        }
        $this->contenu['articles'][] = ['titre' => __('modeles.new_article'), 'texte' => __('modeles.new_article_text')];
    }

    public function supprimerArticle(int $index): void
    {
        $articles = $this->contenu['articles'] ?? [];
        if (count($articles) > 1 && isset($articles[$index])) {
            array_splice($articles, $index, 1);
            $this->contenu['articles'] = $articles;
        }
    }

    public function deplacerArticle(int $index, int $sens): void
    {
        $articles = $this->contenu['articles'] ?? [];
        $cible = $index + ($sens < 0 ? -1 : 1);
        if (isset($articles[$index], $articles[$cible])) {
            [$articles[$index], $articles[$cible]] = [$articles[$cible], $articles[$index]];
            $this->contenu['articles'] = $articles;
        }
    }

    /**
     * @return array<string, list<string>>
     */
    #[Computed]
    public function erreurs(): array
    {
        return app(ModelesActes::class)->erreurs($this->typeActe, $this->contenu);
    }

    #[Computed]
    public function modifie(): bool
    {
        $enVigueur = app(ModelesActes::class)->enVigueur($this->typeActe)['contenu'];

        return ! DiffTexte::identiques(self::serialiser($enVigueur), self::serialiser($this->contenu));
    }

    public function enregistrer(ModelesActes $service): void
    {
        $this->authorize('update', ModeleActe::class);
        if ($this->erreurs !== []) {
            $this->toast('error', __('modeles.errors.invalid'), __('modeles.has_errors'));

            return;
        }
        if (! $this->modifie) {
            $this->toast('info', __('modeles.nothing_changed'));

            return;
        }
        $modele = $service->enregistrer($this->typeActe, $this->contenu, $this->note, auth()->user());
        $this->charger();
        $this->toast('success', __('modeles.saved'), __('modeles.saved_text', ['version' => $modele->version]));
    }

    public function annuler(): void
    {
        $this->charger();
    }

    public function revenirOrigine(ModelesActes $service): void
    {
        $this->authorize('update', ModeleActe::class);
        $modele = $service->revenirAOrigine($this->typeActe, auth()->user());
        $this->charger();
        $this->toast('success', __('modeles.restored'), __('modeles.saved_text', ['version' => $modele->version]));
    }

    public function restaurer(int $id, ModelesActes $service): void
    {
        $this->authorize('update', ModeleActe::class);
        $ancienne = ModeleActe::query()->where('type', $this->type)->findOrFail($id);
        $modele = $service->restaurer($ancienne, auth()->user());
        $this->showCompare = false;
        $this->charger();
        $this->toast('success', __('modeles.restored'), __('modeles.saved_text', ['version' => $modele->version]));
    }

    public function comparer(int $id): void
    {
        $this->comparerId = ModeleActe::query()->where('type', $this->type)->findOrFail($id)->id;
        unset($this->comparaison);
        $this->showCompare = true;
    }

    /**
     * @return array{version: int, html: string, identique: bool}|null
     */
    #[Computed]
    public function comparaison(): ?array
    {
        $ancienne = $this->comparerId ? ModeleActe::query()->find($this->comparerId) : null;
        if (! $ancienne) {
            return null;
        }
        $avant = self::serialiser($ancienne->contenu);
        $actuel = self::serialiser(app(ModelesActes::class)->enVigueur($this->typeActe)['contenu']);

        return ['version' => $ancienne->version, 'html' => DiffTexte::html($avant, $actuel, 1), 'identique' => DiffTexte::identiques($avant, $actuel)];
    }

    /**
     * @return Collection<int, ModeleActe>
     */
    #[Computed]
    public function versions(): Collection
    {
        return app(ModelesActes::class)->versions($this->typeActe);
    }

    /**
     * Contrats proposés pour l'aperçu : ceux auxquels ce modèle s'applique.
     *
     * @return Collection<int, Contrat>
     */
    #[Computed]
    public function contratsApercu(): Collection
    {
        $domiciliation = $this->typeActe !== TypeActe::ContratLocation;
        $resiliation = $this->typeActe === TypeActe::Resiliation;
        if ($this->typeActe === TypeActe::Avenant) {
            // Avenant : tous les contrats, ceux qui ont des avenants en premier.
            return Contrat::query()->with(['client', 'formule', 'bureau'])->withCount('avenants')
                ->orderByDesc('date_debut')->limit(200)->get()
                ->sortBy(fn (Contrat $c) => ($c->avenants_count > 0 ? '0' : '1').$c->client->raison_sociale)->values()->take(80);
        }

        // Client complet : l'aperçu reprend son identifiant, son adresse et son compte.
        $contrats = Contrat::query()->with(['client', 'formule', 'bureau'])
            ->orderByDesc('date_debut')->limit(200)->get();

        // Résiliation : tous les contrats, les résiliés en premier (dates simulées pour les autres).
        return $resiliation
            ? $contrats->sortBy(fn (Contrat $c) => ($c->statut === StatutContrat::Resilie ? '0' : '1').$c->client->raison_sociale)->values()->take(80)
            : $contrats->filter(fn (Contrat $c) => $c->formule->estDomiciliation() === $domiciliation)
                ->sortBy('client.raison_sociale')->values()->take(80);
    }

    /**
     * Dernier avenant du contrat, ou avenant fictif (redevance +10 % le mois prochain) pour l'aperçu.
     */
    public static function avenantApercu(Contrat $contrat): Avenant
    {
        $avenant = $contrat->avenants()->latest('id')->first();
        if ($avenant !== null) {
            return $avenant;
        }
        $effet = CarbonImmutable::today()->addMonthNoOverflow()->startOfMonth();
        $avenant = new Avenant([
            'contrat_id' => $contrat->id,
            'contrat_origine_id' => $contrat->id,
            'numero' => 1,
            'date_effet' => $effet->min($contrat->date_fin)->max($contrat->date_debut),
            'change_prix' => true,
            'prix_mensuel' => $contrat->prixMensuelEffectif()->increaseBy(1000),
            'avant' => Avenants::conditions($contrat),
        ]);
        $avenant->created_at = CarbonImmutable::now();
        $avenant->setRelation('contrat', $contrat);

        return $avenant;
    }

    #[Computed]
    public function apercu(): ?string
    {
        $contrat = $this->contratsApercu->firstWhere('id', $this->contratId) ?? $this->contratsApercu->first();
        if (! $contrat) {
            return null;
        }
        $contenu = $this->contenu;
        if ($this->typeActe === TypeActe::Attestation) {
            return view('documents.actes.attestation', ['acte' => Actes::attestation($contrat, CarbonImmutable::today(), $contenu)])->render();
        }

        if ($this->typeActe === TypeActe::Resiliation) {
            return view('documents.actes.resiliation', ['acte' => Actes::resiliation($contrat, $contenu)])->render();
        }

        if ($this->typeActe === TypeActe::Avenant) {
            return view('documents.actes.contrat', ['acte' => Actes::avenant(self::avenantApercu($contrat), $contenu)])->render();
        }

        return view('documents.actes.contrat', ['acte' => Actes::contrat($contrat, $contenu)])->render();
    }

    /**
     * Texte comparable d'un contenu : titre, puis chaque article (titre et texte).
     *
     * @param  array<string, mixed>  $contenu
     */
    public static function serialiser(array $contenu): string
    {
        $lignes = ['# '.trim((string) ($contenu['titre'] ?? '')), ''];
        if (isset($contenu['articles']) && is_array($contenu['articles'])) {
            foreach (array_values($contenu['articles']) as $i => $a) {
                $lignes[] = '## Article '.($i + 1).' – '.trim((string) ($a['titre'] ?? ''));
                $lignes[] = trim(str_replace("\r\n", "\n", (string) ($a['texte'] ?? '')));
                $lignes[] = '';
            }
        } else {
            $lignes[] = trim(str_replace("\r\n", "\n", (string) ($contenu['texte'] ?? '')));
        }

        return implode("\n", $lignes);
    }

    public function render(): View
    {
        return view('livewire.parametres.modeles-documents', [
            'types' => TypeActe::cases(),
        ]);
    }
}
