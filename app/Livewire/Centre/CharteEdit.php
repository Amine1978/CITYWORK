<?php

namespace App\Livewire\Centre;

use App\Enums\Permission;
use App\Models\Centre;
use App\Services\Marque;
use App\Support\Charte\Charte;
use App\Support\Charte\Couleur;
use App\Support\Charte\ExtracteurPalette;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Logo (fond clair et fond sombre) et charte de couleurs du centre, avec proposition
 * automatique à partir du logo et contrôle des contrastes avant application.
 */
#[Title('Logo et charte')]
class CharteEdit extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $fichierLogo = null;

    public ?TemporaryUploadedFile $fichierLogoSombre = null;

    public string $primaire = '';

    public string $secondaire = '';

    public string $accent = '';

    /** @var list<array{hex: string, part: float}> */
    public array $couleursLogo = [];

    public function mount(): void
    {
        $this->authorize(Permission::CharteGerer->value);
        $this->remplir(Charte::couleurs());
    }

    public function updatedFichierLogo(Marque $marque): void
    {
        $this->televerser($marque, 'fichierLogo', 'logo');
        $this->proposer();
    }

    public function updatedFichierLogoSombre(Marque $marque): void
    {
        $this->televerser($marque, 'fichierLogoSombre', 'logo_sombre');
    }

    public function supprimerLogo(Marque $marque, string $variante): void
    {
        $this->authorize(Permission::CharteGerer->value);
        $marque->supprimer($variante);
        activity('parametres')->log($variante === 'logo' ? 'Logo supprimé' : 'Logo pour fond sombre supprimé');
        $this->dispatch('toast', type: 'success', title: __('charte.logo_removed'));
    }

    /**
     * Propose la charte tirée du logo (sans l'appliquer).
     */
    public function proposer(): void
    {
        $marque = app(Marque::class);
        $chemin = $marque->chemin('logo');
        $resultat = $chemin !== null ? app(ExtracteurPalette::class)->depuisFichier($chemin, $marque->mime($chemin)) : null;
        if ($resultat === null) {
            $this->dispatch('toast', type: 'warning', title: __('charte.no_colors_title'), message: __('charte.no_colors'));

            return;
        }
        $this->couleursLogo = $resultat['couleurs'];
        $this->remplir($resultat['proposition']);
        $this->dispatch('toast', type: 'info', title: __('charte.proposed_title'), message: __('charte.proposed'));
    }

    public function appliquer(): void
    {
        $this->authorize(Permission::CharteGerer->value);
        $this->validate([
            'primaire' => ['required', 'regex:/^#?[0-9a-fA-F]{6}$/'],
            'secondaire' => ['required', 'regex:/^#?[0-9a-fA-F]{6}$/'],
            'accent' => ['required', 'regex:/^#?[0-9a-fA-F]{6}$/'],
        ], [], ['primaire' => __('charte.roles.primaire'), 'secondaire' => __('charte.roles.secondaire'), 'accent' => __('charte.roles.accent')]);

        $couleurs = $this->couleurs();
        Centre::current()->update(['charte' => $couleurs === Charte::ORIGINE ? null : $couleurs]);

        session()->flash('toast', ['type' => 'success', 'title' => __('charte.applied_title'), 'message' => __('charte.applied')]);
        $this->redirectRoute('charte.edit', navigate: false);
    }

    public function origine(): void
    {
        $this->remplir(Charte::ORIGINE);
    }

    /**
     * @return array{primaire: string, secondaire: string, accent: string}
     */
    private function couleurs(): array
    {
        return [
            'primaire' => Couleur::normaliser($this->primaire) ?? Charte::ORIGINE['primaire'],
            'secondaire' => Couleur::normaliser($this->secondaire) ?? Charte::ORIGINE['secondaire'],
            'accent' => Couleur::normaliser($this->accent) ?? Charte::ORIGINE['accent'],
        ];
    }

    /**
     * @param  array{primaire: string, secondaire: string, accent: string}  $couleurs
     */
    private function remplir(array $couleurs): void
    {
        $this->primaire = $couleurs['primaire'];
        $this->secondaire = $couleurs['secondaire'];
        $this->accent = $couleurs['accent'];
    }

    private function televerser(Marque $marque, string $propriete, string $variante): void
    {
        $this->authorize(Permission::CharteGerer->value);
        $this->validate([$propriete => ['required', 'file', 'max:1024', 'mimetypes:image/png,image/jpeg,image/webp,image/svg+xml,text/xml,application/xml,text/plain']], [], [$propriete => __('charte.logo')]);

        /** @var TemporaryUploadedFile $fichier */
        $fichier = $this->{$propriete};
        try {
            $marque->enregistrer($fichier, $variante);
        } catch (\RuntimeException $e) {
            $this->addError($propriete, $e->getMessage());

            return;
        } finally {
            $this->reset($propriete);
        }

        activity('parametres')->log($variante === 'logo' ? 'Logo mis à jour' : 'Logo pour fond sombre mis à jour');
        $this->dispatch('toast', type: 'success', title: __('charte.logo_saved'));
    }

    public function render(Marque $marque): View
    {
        $couleurs = $this->couleurs();
        $chemin = $marque->chemin('logo');
        $taille = $chemin !== null && $marque->mime($chemin) !== 'image/svg+xml' ? @getimagesize($chemin) : null;

        return view('livewire.centre.charte-edit', [
            'couleurs' => $couleurs,
            'palette' => Charte::palette($couleurs),
            'controles' => Charte::controles($couleurs),
            'appliquee' => Charte::couleurs(),
            'logo' => $marque->url('logo'),
            'logoSombre' => $marque->url('logo_sombre'),
            'basseResolution' => is_array($taille) && $taille[0] < 400,
            'taille' => is_array($taille) ? $taille[0].' × '.$taille[1].' px' : null,
        ]);
    }
}
