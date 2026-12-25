<?php

namespace App\Livewire\Parametres;

use App\Enums\Permission;
use App\Jobs\ExecuterSauvegarde;
use App\Livewire\Concerns\Toasts;
use App\Models\Sauvegarde;
use App\Models\SauvegardeDestination;
use App\Models\SauvegardeReglage;
use App\Services\Sauvegardes\Destinations\Fabrique;
use App\Services\Sauvegardes\Sauvegardes as Service;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Paramètres → Sauvegardes : sauvegarde manuelle, archives (téléchargement sur le PC),
 * planification automatique, mot de passe des archives et destinations des copies
 * (dossier, SFTP/FTP, S3, Google Drive, Dropbox, OneDrive, PC par jeton).
 */
#[Title('Sauvegardes')]
class Sauvegardes extends Component
{
    use Toasts, WithPagination;

    /** Champs de configuration par type ; « secret » : jamais réaffiché, vide = inchangé. */
    public const CHAMPS = [
        'dossier' => ['chemin' => 'texte'],
        'sftp' => ['hote' => 'texte', 'port' => 'nombre', 'utilisateur' => 'texte', 'mot_de_passe' => 'secret', 'dossier' => 'texte', 'empreinte' => 'texte'],
        'ftp' => ['hote' => 'texte', 'port' => 'nombre', 'utilisateur' => 'texte', 'mot_de_passe' => 'secret', 'dossier' => 'texte', 'tls' => 'case'],
        's3' => ['endpoint' => 'texte', 'region' => 'texte', 'bucket' => 'texte', 'cle_acces' => 'texte', 'secret' => 'secret', 'prefixe' => 'texte', 'chemin_style' => 'case'],
        'gdrive' => ['client_id' => 'texte', 'client_secret' => 'secret', 'dossier' => 'texte'],
        'dropbox' => ['client_id' => 'texte', 'client_secret' => 'secret', 'dossier' => 'texte'],
        'onedrive' => ['client_id' => 'texte', 'client_secret' => 'secret', 'dossier' => 'texte'],
        'pc' => [],
    ];

    /** Champs obligatoires par type (les secrets seulement à la création). */
    private const REQUIS = [
        'dossier' => ['chemin'],
        'sftp' => ['hote', 'utilisateur', 'mot_de_passe'],
        'ftp' => ['hote', 'utilisateur', 'mot_de_passe'],
        's3' => ['endpoint', 'bucket', 'cle_acces', 'secret'],
        'gdrive' => ['client_id', 'client_secret'],
        'dropbox' => ['client_id', 'client_secret'],
        'onedrive' => ['client_id', 'client_secret'],
        'pc' => [],
    ];

    // Réglages
    public string $frequence = 'quotidienne';

    public string $heure = '02:30';

    public int|string $jourSemaine = 1;

    public int|string $conservationLocale = 14;

    public int|string $conservationDistante = 90;

    public bool $inclureCle = true;

    public string $motDePasse = '';

    public string $motDePasseConfirmation = '';

    // Destination (tiroir)
    public bool $showDestination = false;

    public ?int $destinationId = null;

    public string $type = 'gdrive';

    public string $nom = '';

    public bool $actif = true;

    /** @var array<string, string|bool> */
    public array $cfg = [];

    // Jeton d'un PC, affiché une seule fois
    public ?string $jeton = null;

    public ?int $jetonDestinationId = null;

    public bool $showJeton = false;

    public ?int $suppressionId = null;

    public bool $showSuppression = false;

    public function mount(): void
    {
        $r = SauvegardeReglage::courant();
        $this->frequence = $r->frequence;
        $this->heure = $r->heure;
        $this->jourSemaine = $r->jour_semaine;
        $this->conservationLocale = $r->conservation_locale;
        $this->conservationDistante = $r->conservation_distante_jours;
        $this->inclureCle = $r->inclure_cle;
    }

    // --- Réglages -------------------------------------------------------------

    public function enregistrerReglages(): void
    {
        $this->autoriser();
        $this->validate([
            'frequence' => ['required', Rule::in(SauvegardeReglage::FREQUENCES)],
            'heure' => ['required', 'date_format:H:i'],
            'jourSemaine' => ['required', 'integer', 'between:1,7'],
            'conservationLocale' => ['required', 'integer', 'between:1,365'],
            'conservationDistante' => ['required', 'integer', 'between:0,3650'],
            'motDePasse' => ['nullable', 'string', 'min:10', 'max:128', 'confirmed:motDePasseConfirmation'],
        ], [], [
            'heure' => __('sauvegardes.reglages.heure'),
            'conservationLocale' => __('sauvegardes.reglages.conservation_locale'),
            'conservationDistante' => __('sauvegardes.reglages.conservation_distante'),
            'motDePasse' => __('sauvegardes.reglages.mot_de_passe'),
        ]);

        $r = SauvegardeReglage::courant();
        $r->fill([
            'frequence' => $this->frequence,
            'heure' => $this->heure,
            'jour_semaine' => (int) $this->jourSemaine,
            'conservation_locale' => (int) $this->conservationLocale,
            'conservation_distante_jours' => (int) $this->conservationDistante,
            'inclure_cle' => $this->inclureCle,
        ]);
        $nouveau = $this->motDePasse !== '';
        if ($nouveau) {
            $r->mot_de_passe = $this->motDePasse;
        }
        $r->save();
        $this->reset('motDePasse', 'motDePasseConfirmation');

        activity('sauvegardes')->event('updated')->withProperties(['frequence' => $r->frequence, 'heure' => $r->heure, 'mot_de_passe_change' => $nouveau])
            ->log(__('sauvegardes.reglages.log'));
        $this->toast('success', __('sauvegardes.reglages.saved'), $nouveau ? __('sauvegardes.reglages.saved_password') : '');
    }

    // --- Archives -------------------------------------------------------------

    public function sauvegarderMaintenant(Service $service): void
    {
        $this->autoriser();
        try {
            $s = $service->demarrer('manuelle', (int) auth()->id());
        } catch (DomainException $e) {
            $this->toast('error', __('sauvegardes.errors.impossible'), $e->getMessage());

            return;
        }
        ExecuterSauvegarde::dispatch($s->id);
        $s->refresh();
        match ($s->statut) {
            Sauvegarde::REUSSIE => $this->toast('success', __('sauvegardes.done', ['fichier' => $s->fichier]), __('sauvegardes.done_text', ['taille' => $s->tailleLisible()])),
            Sauvegarde::ECHEC => $this->toast('error', __('sauvegardes.failed'), (string) $s->message),
            default => $this->toast('info', __('sauvegardes.started'), __('sauvegardes.started_text')),
        };
    }

    /** Renvoie l'archive aux destinations où la copie manque ou a échoué. */
    public function recopier(int $id, Service $service): void
    {
        $this->autoriser();
        $s = Sauvegarde::query()->findOrFail($id);
        if (! $s->disponible()) {
            $this->toast('error', __('sauvegardes.errors.archive_absente'));

            return;
        }
        $faites = $s->copies()->where('statut', 'envoyee')->pluck('destination_id')->all();
        $echecs = 0;
        foreach (SauvegardeDestination::query()->where('actif', true)->where('type', '!=', 'pc')->whereNotIn('id', $faites)->get() as $d) {
            if ($d->estConnectee() && $service->copier($s, $d)->statut !== 'envoyee') {
                $echecs++;
            }
        }
        $echecs === 0
            ? $this->toast('success', __('sauvegardes.copies.renvoyees'))
            : $this->toast('error', __('sauvegardes.copies.echecs', ['n' => $echecs]));
    }

    public function confirmerSuppression(int $id): void
    {
        $this->autoriser();
        $this->suppressionId = $id;
        $this->showSuppression = true;
    }

    public function supprimerArchive(Service $service): void
    {
        $this->autoriser();
        $s = Sauvegarde::query()->findOrFail((int) $this->suppressionId);
        $service->supprimerLocale($s);
        activity('sauvegardes')->event('deleted')->withProperties(['fichier' => $s->fichier])->log(__('sauvegardes.log_delete', ['fichier' => $s->fichier]));
        $this->suppressionId = null;
        $this->showSuppression = false;
        $this->toast('success', __('sauvegardes.deleted', ['fichier' => $s->fichier]));
    }

    // --- Destinations ---------------------------------------------------------

    public function nouvelleDestination(string $type = 'gdrive'): void
    {
        $this->autoriser();
        $this->resetErrorBag();
        $this->destinationId = null;
        $this->type = array_key_exists($type, self::CHAMPS) ? $type : 'gdrive';
        $this->nom = __('sauvegardes.types.'.$this->type);
        $this->actif = true;
        $this->cfg = $this->cfgDefaut($this->type);
        $this->showDestination = true;
    }

    public function updatedType(): void
    {
        if ($this->destinationId === null) {
            $this->nom = __('sauvegardes.types.'.$this->type);
            $this->cfg = $this->cfgDefaut($this->type);
        }
    }

    public function modifierDestination(int $id): void
    {
        $this->autoriser();
        $this->resetErrorBag();
        $d = SauvegardeDestination::query()->findOrFail($id);
        $this->destinationId = $d->id;
        $this->type = $d->type;
        $this->nom = $d->nom;
        $this->actif = $d->actif;
        $this->cfg = [];
        foreach (self::CHAMPS[$d->type] ?? [] as $champ => $genre) {
            $this->cfg[$champ] = match ($genre) {
                'secret' => '',
                'case' => $d->cfg($champ, '1') === '1',
                default => $d->cfg($champ),
            };
        }
        $this->showDestination = true;
    }

    public function enregistrerDestination(): void
    {
        $this->autoriser();
        $existante = $this->destinationId ? SauvegardeDestination::query()->findOrFail($this->destinationId) : null;
        $type = $existante->type ?? $this->type;

        $regles = ['type' => ['required', Rule::in(SauvegardeDestination::TYPES)], 'nom' => ['required', 'string', 'max:80']];
        $noms = ['nom' => __('sauvegardes.champs.nom')];
        foreach (self::CHAMPS[$type] ?? [] as $champ => $genre) {
            $requis = in_array($champ, self::REQUIS[$type] ?? [], true) && ! ($genre === 'secret' && $existante !== null);
            $regles['cfg.'.$champ] = match ($genre) {
                'case' => ['boolean'],
                'nombre' => ['nullable', 'integer', 'between:1,65535'],
                default => [$requis ? 'required' : 'nullable', 'string', 'max:500'],
            };
            $noms['cfg.'.$champ] = __('sauvegardes.champs.'.$champ);
        }
        if ($type === 's3') {
            $regles['cfg.endpoint'][] = 'url:https,http';
        }
        $this->validate($regles, [], $noms);

        $config = $existante !== null ? $existante->config : [];
        foreach (self::CHAMPS[$type] ?? [] as $champ => $genre) {
            $valeur = $this->cfg[$champ] ?? '';
            if ($genre === 'secret' && $valeur === '') {
                continue; // inchangé
            }
            $config[$champ] = $genre === 'case' ? ($valeur ? '1' : '0') : trim((string) $valeur);
        }

        $d = $existante ?? new SauvegardeDestination(['type' => $type]);
        $d->fill(['nom' => trim($this->nom), 'actif' => $this->actif, 'config' => $config])->save();
        $this->showDestination = false;

        if ($existante === null && $d->estPc()) {
            $this->genererJeton($d);

            return;
        }
        $this->toast('success', __('sauvegardes.destinations.saved', ['nom' => $d->nom]),
            $d->estOauth() && ! $d->estConnectee() ? __('sauvegardes.destinations.a_connecter') : '');
    }

    public function testerDestination(int $id, Fabrique $fabrique): void
    {
        $this->autoriser();
        $d = SauvegardeDestination::query()->findOrFail($id);
        if ($d->estPc()) {
            return;
        }
        try {
            $fabrique->pour($d)->tester();
            $d->update(['dernier_statut' => 'ok', 'dernier_message' => null]);
            $this->toast('success', __('sauvegardes.destinations.test_ok', ['nom' => $d->nom]));
        } catch (Throwable $e) {
            $d->update(['dernier_statut' => 'echec', 'dernier_message' => Str::limit($e->getMessage(), 480)]);
            $this->toast('error', __('sauvegardes.destinations.test_ko', ['nom' => $d->nom]), $e->getMessage());
        }
    }

    public function basculerDestination(int $id): void
    {
        $this->autoriser();
        $d = SauvegardeDestination::query()->findOrFail($id);
        $d->update(['actif' => ! $d->actif]);
    }

    public function supprimerDestination(int $id): void
    {
        $this->autoriser();
        $d = SauvegardeDestination::query()->findOrFail($id);
        $nom = $d->nom;
        $d->delete();
        $this->toast('success', __('sauvegardes.destinations.deleted', ['nom' => $nom]), __('sauvegardes.destinations.deleted_text'));
    }

    /** Nouveau jeton pour un PC (l'ancien cesse de fonctionner). */
    public function nouveauJeton(int $id): void
    {
        $this->autoriser();
        $d = SauvegardeDestination::query()->where('type', 'pc')->findOrFail($id);
        $this->genererJeton($d);
    }

    public function fermerJeton(): void
    {
        $this->jeton = null;
        $this->jetonDestinationId = null;
        $this->showJeton = false;
    }

    /** Script PowerShell de récupération, avec le jeton (seulement juste après sa création). */
    public function telechargerScript(): ?StreamedResponse
    {
        $this->autoriser();
        if ($this->jeton === null) {
            return null;
        }
        $script = view('sauvegardes.recuperer-ps1', ['url' => route('sauvegardes.recuperer'), 'jeton' => $this->jeton])->render();

        return response()->streamDownload(fn () => print (str_replace("\n", "\r\n", $script)), 'recuperer-sauvegardes-citywork.ps1', [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }

    public function render(Service $service): View
    {
        $reglage = SauvegardeReglage::courant();
        $sauvegardes = Sauvegarde::query()->with(['copies.destination:id,nom,type', 'auteur:id,name'])->orderByDesc('id')->paginate(15);
        $derniere = Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->orderByDesc('id')->first()
            ?? Sauvegarde::query()->where('statut', Sauvegarde::SUPPRIMEE)->orderByDesc('id')->first();

        return view('livewire.parametres.sauvegardes', [
            'sauvegardes' => $sauvegardes,
            'destinations' => SauvegardeDestination::query()->orderBy('id')->get(),
            'derniere' => $derniere,
            'prochaine' => $reglage->prochaineEcheance(CarbonImmutable::now()),
            'aMotDePasse' => $service->motDePasse() !== null,
            'enCours' => Sauvegarde::query()->where('statut', Sauvegarde::EN_COURS)->exists(),
            'redirectionOauth' => route('sauvegardes.oauth'),
            'urlRecuperation' => route('sauvegardes.recuperer'),
            'suppression' => $this->suppressionId ? Sauvegarde::query()->find($this->suppressionId) : null,
        ]);
    }

    private function genererJeton(SauvegardeDestination $d): void
    {
        $jeton = 'cwb_'.Str::random(48);
        $d->update(['jeton_hash' => hash('sha256', $jeton)]);
        $this->jeton = $jeton;
        $this->jetonDestinationId = $d->id;
        $this->showJeton = true;
        activity('sauvegardes')->event('updated')->withProperties(['destination' => $d->nom])->log(__('sauvegardes.destinations.log_jeton', ['nom' => $d->nom]));
    }

    /**
     * @return array<string, string|bool>
     */
    private function cfgDefaut(string $type): array
    {
        $cfg = [];
        foreach (self::CHAMPS[$type] ?? [] as $champ => $genre) {
            $cfg[$champ] = match (true) {
                $genre === 'case' => true,
                $champ === 'port' => $type === 'sftp' ? '22' : '21',
                $champ === 'dossier' => in_array($type, SauvegardeDestination::OAUTH, true) ? 'CITYWORK sauvegardes' : 'citywork-sauvegardes',
                $champ === 'region' => 'us-east-1',
                $champ === 'prefixe' => 'citywork',
                default => '',
            };
        }

        return $cfg;
    }

    private function autoriser(): void
    {
        abort_unless(auth()->user()?->can(Permission::SauvegardesGerer->value), 403);
    }
}
