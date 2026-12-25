<?php

use App\Enums\Role;
use App\Livewire\Parametres\Sauvegardes as SauvegardesPage;
use App\Models\Sauvegarde;
use App\Models\SauvegardeCopie;
use App\Models\SauvegardeDestination;
use App\Models\SauvegardeReglage;
use App\Services\Sauvegardes\BaseDeDonnees;
use App\Services\Sauvegardes\Destinations\GoogleDriveDestination;
use App\Services\Sauvegardes\Sauvegardes;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** Base factice : un petit fichier SQL, sans appeler mysqldump. */
class BaseFactice implements BaseDeDonnees
{
    public ?string $importe = null;

    public function exporter(string $fichier): int
    {
        file_put_contents($fichier, "-- CITYWORK\nCREATE TABLE t (id int);\n");

        return 42;
    }

    public function importer(string $fichier): void
    {
        $this->importe = (string) file_get_contents($fichier);
    }
}

beforeEach(function () {
    // Stockage isolé : les sauvegardes et restaurations ne touchent pas au vrai storage/app.
    $this->stockage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'citywork-sauvegardes-'.uniqid();
    File::ensureDirectoryExists($this->stockage.'/app/private');
    File::ensureDirectoryExists($this->stockage.'/app/public');
    $this->vraiStockage = app()->storagePath();
    app()->useStoragePath($this->stockage);
    $this->base = new BaseFactice;
    app()->instance(BaseDeDonnees::class, $this->base);
    $this->actingAs(userWithRole(Role::Admin));
    SauvegardeReglage::courant()->update(['mot_de_passe' => 'MotDePasseSolide2027']);
    File::ensureDirectoryExists(storage_path('app/private/dossiers'));
    file_put_contents(storage_path('app/private/dossiers/test-sauvegarde.txt'), 'piece');
    $this->distant = $this->stockage.'/distant';
});

afterEach(function () {
    app()->useStoragePath($this->vraiStockage);
    File::deleteDirectory($this->stockage);
});

it('crée une archive chiffrée AES-256 avec la base, les fichiers, la clé et le manifeste', function () {
    $s = app(Sauvegardes::class)->lancer('manuelle');

    expect($s->statut)->toBe(Sauvegarde::REUSSIE)
        ->and($s->fichier)->toMatch('/^citywork-\d{8}-\d{6}\.zip$/')
        ->and($s->sha256)->toBe(hash_file('sha256', $s->chemin()))
        ->and($s->contenu['tables'])->toBe(42);

    $zip = new ZipArchive;
    $zip->open($s->chemin());
    expect($zip->statName('base.sql')['encryption_method'])->toBe(ZipArchive::EM_AES_256)
        ->and($zip->getFromName('base.sql'))->toBeFalse(); // sans mot de passe : illisible

    $zip->setPassword('MotDePasseSolide2027');
    expect($zip->getFromName('base.sql'))->toContain('CREATE TABLE t')
        ->and($zip->getFromName('fichiers/private/dossiers/test-sauvegarde.txt'))->toBe('piece')
        ->and($zip->getFromName('cle-application.txt'))->toContain('APP_KEY='.config('app.key'))
        ->and(json_decode((string) $zip->getFromName('manifest.json'), true)['application'])->toBe('CITYWORK')
        ->and($zip->locateName('fichiers/private/sauvegardes/'.$s->fichier))->toBeFalse();
    $zip->close();
});

it('refuse de sauvegarder sans mot de passe des archives', function () {
    SauvegardeReglage::courant()->update(['mot_de_passe' => null]);

    expect(fn () => app(Sauvegardes::class)->lancer('manuelle'))->toThrow(DomainException::class);
    expect(Sauvegarde::query()->count())->toBe(0);
});

it('copie vers un dossier, garde le nombre d’archives réglé et supprime les vieilles copies', function () {
    $dest = SauvegardeDestination::query()->create(['type' => 'dossier', 'nom' => 'NAS', 'config' => ['chemin' => $this->distant]]);
    SauvegardeReglage::courant()->update(['conservation_locale' => 1, 'conservation_distante_jours' => 30]);

    $premiere = app(Sauvegardes::class)->lancer('manuelle');
    expect(is_file($this->distant.'/'.$premiere->fichier))->toBeTrue()
        ->and($premiere->copies()->first()->statut)->toBe('envoyee')
        ->and($dest->fresh()->dernier_statut)->toBe('ok');

    $this->travel(40)->days();
    $seconde = app(Sauvegardes::class)->lancer('manuelle');

    expect($premiere->fresh()->statut)->toBe(Sauvegarde::SUPPRIMEE)
        ->and(is_file($premiere->chemin()))->toBeFalse()
        ->and(is_file($this->distant.'/'.$premiere->fichier))->toBeFalse()
        ->and(SauvegardeCopie::query()->where('sauvegarde_id', $premiere->id)->value('statut'))->toBe('supprimee')
        ->and($seconde->disponible())->toBeTrue();
});

it('envoie vers un stockage S3 avec une signature AWS V4', function () {
    Http::fake(['*' => Http::response('', 200)]);
    SauvegardeDestination::query()->create(['type' => 's3', 'nom' => 'OVH', 'config' => [
        'endpoint' => 'https://s3.gra.io.cloud.ovh.net', 'region' => 'gra', 'bucket' => 'citywork',
        'cle_acces' => 'AKIA123', 'secret' => 'secret', 'prefixe' => 'sauvegardes', 'chemin_style' => '1',
    ]]);

    $s = app(Sauvegardes::class)->lancer('manuelle');

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && $r->url() === 'https://s3.gra.io.cloud.ovh.net/citywork/sauvegardes/'.$s->fichier
        && str_starts_with($r->header('Authorization')[0], 'AWS4-HMAC-SHA256 Credential=AKIA123/')
        && str_contains($r->header('Authorization')[0], '/gra/s3/aws4_request'));
    expect($s->copies()->value('id_distant'))->toBe('sauvegardes/'.$s->fichier);
});

it('envoie vers Google Drive après rafraîchissement du jeton, et note l’échec d’une destination', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'jeton-acces']),
        'www.googleapis.com/drive/v3/files?fields=id' => Http::response(['id' => 'dossier-1']),
        'www.googleapis.com/upload/drive/v3/files*' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/session/abc']),
        'www.googleapis.com/upload/session/abc' => Http::response(['id' => 'fichier-9']),
        'graph.microsoft.com/*' => Http::response(['error' => ['message' => 'Quota dépassé']], 507),
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'jeton-ms']),
    ]);
    $drive = SauvegardeDestination::query()->create(['type' => 'gdrive', 'nom' => 'Drive', 'config' => ['client_id' => 'id', 'client_secret' => 's', 'refresh_token' => 'r', 'dossier' => 'CITYWORK']]);
    $onedrive = SauvegardeDestination::query()->create(['type' => 'onedrive', 'nom' => 'OneDrive', 'config' => ['client_id' => 'id', 'client_secret' => 's', 'refresh_token' => 'r']]);
    $nonConnecte = SauvegardeDestination::query()->create(['type' => 'dropbox', 'nom' => 'Dropbox', 'config' => ['client_id' => 'id', 'client_secret' => 's']]);

    $s = app(Sauvegardes::class)->lancer('manuelle');

    expect($s->statut)->toBe(Sauvegarde::REUSSIE)
        ->and($s->copies()->where('destination_id', $drive->id)->value('id_distant'))->toBe('fichier-9')
        ->and($drive->fresh()->config['dossier_id'])->toBe('dossier-1')
        ->and($s->copies()->where('destination_id', $onedrive->id)->value('statut'))->toBe('echec')
        ->and($onedrive->fresh()->dernier_message)->toContain('Quota dépassé')
        ->and($s->copies()->where('destination_id', $nonConnecte->id)->exists())->toBeFalse();
    Http::assertSent(fn (Request $r) => $r->url() === 'https://www.googleapis.com/upload/session/abc' && $r->hasHeader('Content-Range'));
});

it('construit le lien d’autorisation OAuth et enregistre le jeton au retour', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'a', 'refresh_token' => 'rafraichi'])]);
    $d = SauvegardeDestination::query()->create(['type' => 'gdrive', 'nom' => 'Drive', 'config' => ['client_id' => 'mon-id', 'client_secret' => 's']]);

    $reponse = $this->get(route('sauvegardes.connecter', $d));
    $lien = $reponse->headers->get('Location');
    expect($lien)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')->toContain('client_id=mon-id')->toContain('access_type=offline');
    parse_str((string) parse_url($lien, PHP_URL_QUERY), $q);

    $this->get(route('sauvegardes.oauth', ['state' => $q['state'], 'code' => 'code-1']))->assertRedirect(route('sauvegardes.index'));
    expect($d->fresh()->config['refresh_token'])->toBe('rafraichi')
        ->and((new GoogleDriveDestination($d->fresh()))->lienAutorisation('x', 'y'))->toContain('drive.file');

    // État falsifié : refusé.
    $this->get(route('sauvegardes.oauth', ['state' => 'faux', 'code' => 'c']))->assertForbidden();
});

it('laisse un PC récupérer la dernière archive avec son jeton', function () {
    $s = app(Sauvegardes::class)->lancer('manuelle');

    Livewire::test(SauvegardesPage::class)
        ->call('nouvelleDestination', 'pc')
        ->set('nom', 'PC accueil')
        ->call('enregistrerDestination')
        ->assertHasNoErrors()
        ->assertSet('showJeton', true)
        ->assertSee('cwb_');
    $pc = SauvegardeDestination::query()->where('type', 'pc')->firstOrFail();
    $jeton = Livewire::test(SauvegardesPage::class)->call('nouveauJeton', $pc->id)->get('jeton');

    $this->get(route('sauvegardes.recuperer'))->assertNotFound();
    $this->withToken('cwb_faux')->get(route('sauvegardes.recuperer'))->assertNotFound();
    $this->withToken($jeton)->get(route('sauvegardes.recuperer'))
        ->assertOk()
        ->assertHeader('X-Sauvegarde-Nom', $s->fichier)
        ->assertHeader('X-Sauvegarde-Sha256', $s->sha256);
    expect($pc->fresh()->derniere_copie_le)->not->toBeNull();

    $script = Livewire::test(SauvegardesPage::class)->call('nouveauJeton', $pc->id)->call('telechargerScript');
    $script->assertFileDownloaded('recuperer-sauvegardes-citywork.ps1');
});

it('sauvegarde automatiquement à l’échéance réglée, une seule fois', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 01:00', 'Africa/Tunis'));
    SauvegardeReglage::courant()->update(['frequence' => 'quotidienne', 'heure' => '02:30']);
    $service = app(Sauvegardes::class);

    // La veille à 02:30 n'a pas été sauvegardée : due.
    expect($service->automatiqueDue())->toBeTrue();
    $this->artisan('citywork:sauvegarder', ['--auto' => true])->assertSuccessful();
    expect(Sauvegarde::query()->where('declenchement', 'automatique')->count())->toBe(1)
        ->and($service->automatiqueDue())->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2027-03-10 02:45', 'Africa/Tunis'));
    expect($service->automatiqueDue())->toBeTrue();

    SauvegardeReglage::courant()->update(['frequence' => 'desactivee']);
    expect($service->automatiqueDue())->toBeFalse();
});

it('réserve la page à l’administrateur et règle mot de passe et destinations', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('sauvegardes.index'))->assertForbidden();

    $this->actingAs(userWithRole(Role::Admin));
    $this->get(route('sauvegardes.index'))->assertOk()->assertSee('Sauvegarder maintenant');

    Livewire::test(SauvegardesPage::class)
        ->set('motDePasse', 'court')
        ->call('enregistrerReglages')
        ->assertHasErrors(['motDePasse'])
        ->set('motDePasse', 'UnNouveauSecret2027')
        ->set('motDePasseConfirmation', 'UnNouveauSecret2027')
        ->set('frequence', 'hebdomadaire')
        ->set('jourSemaine', 7)
        ->call('enregistrerReglages')
        ->assertHasNoErrors()
        ->call('nouvelleDestination', 'dossier')
        ->set('cfg.chemin', $this->distant)
        ->call('enregistrerDestination')
        ->assertHasNoErrors()
        ->call('sauvegarderMaintenant')
        ->assertDispatched('toast');

    $r = SauvegardeReglage::courant();
    expect($r->mot_de_passe)->toBe('UnNouveauSecret2027')
        ->and($r->frequence)->toBe('hebdomadaire')
        ->and(Sauvegarde::query()->where('declenchement', 'manuelle')->value('statut'))->toBe(Sauvegarde::REUSSIE)
        ->and(SauvegardeCopie::query()->value('statut'))->toBe('envoyee');

    $s = Sauvegarde::query()->firstOrFail();
    $this->get(route('sauvegardes.download', $s))->assertOk()->assertDownload($s->fichier);
});

it('restaure une archive : base rejouée et fichiers remis en place', function () {
    $s = app(Sauvegardes::class)->lancer('manuelle');
    unlink(storage_path('app/private/dossiers/test-sauvegarde.txt'));

    $this->artisan('citywork:restaurer', ['archive' => $s->chemin(), '--mot-de-passe' => 'mauvais', '--force' => true])->assertFailed();
    $this->artisan('citywork:restaurer', ['archive' => $s->chemin(), '--mot-de-passe' => 'MotDePasseSolide2027', '--force' => true])->assertSuccessful();

    expect($this->base->importe)->toContain('CREATE TABLE t')
        ->and(file_get_contents(storage_path('app/private/dossiers/test-sauvegarde.txt')))->toBe('piece')
        ->and(is_file($s->chemin()))->toBeTrue()
        ->and(glob(storage_path('app/avant-restauration-*')))->toHaveCount(1);
});
