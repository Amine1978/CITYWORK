<?php

use App\Enums\ModeleFacture;
use App\Enums\Role;
use App\Livewire\Centre\CharteEdit;
use App\Models\Centre;
use App\Services\Documents\WordPiece;
use App\Services\Marque;
use App\Support\Charte\Charte;
use App\Support\Charte\Couleur;
use App\Support\Charte\ExtracteurPalette;
use App\Support\Charte\NettoyeurSvg;
use App\Support\Documents;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpWord\IOFactory;

beforeEach(function () {
    Storage::fake('local');
    $this->logo = resource_path('brand/citywork-logo.png');
});

it('génère des nuances fidèles à la charte d’origine et contrôle les contrastes', function () {
    expect(Charte::nuances('#0E7C7B', 'primary')[600])->toBe('#0E7C7B')
        ->and(Couleur::distance(Charte::nuances('#0E7C7B', 'primary')[50], '#EFFAF9'))->toBeLessThan(0.01)
        ->and(round(Couleur::contraste('#FFFFFF', '#000000'), 1))->toBe(21.0)
        ->and(collect(Charte::controles(Charte::ORIGINE))->every(fn ($c) => $c['ok']))->toBeTrue()
        ->and(Charte::css())->toBe(''); // charte d'origine : rien à surcharger

    // Primaire trop claire : boutons illisibles, contrôle en échec.
    $controles = collect(Charte::controles(['primaire' => '#9CD8FF', 'secondaire' => '#1F3A5F', 'accent' => '#F5A524']));
    expect($controles->firstWhere('cle', 'boutons')['ok'])->toBeTrue(); // échelle recalée : la 600 reste foncée
    expect(Charte::nuances('#1060D8', 'primary')[600])->toBe('#1060D8'); // posée sur la nuance de même luminosité
});

it('propose une charte à partir du logo CITYWORK', function () {
    $r = app(ExtracteurPalette::class)->depuisFichier($this->logo, 'image/png');

    expect($r['proposition'])->toBe(['primaire' => '#1060D8', 'secondaire' => '#1C3868', 'accent' => '#F0E008'])
        ->and(collect(Charte::controles($r['proposition']))->every(fn ($c) => $c['ok']))->toBeTrue()
        ->and(collect($r['couleurs'])->pluck('hex'))->toContain('#F00060', '#28D8D8');
});

it('lit les couleurs d’un logo SVG', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="#7C3AED" width="50" height="50"/><rect fill="#7C3AED" x="50" width="5" height="5"/><circle fill="#FACC15" r="4"/><rect style="fill:#ffffff"/></svg>';
    $r = app(ExtracteurPalette::class)->proposer(['#7C3AED' => 10, '#FACC15' => 4]);

    expect($r['proposition']['primaire'])->toBe('#7C3AED')->and($r['proposition']['accent'])->toBe('#FACC15');
    $chemin = tempnam(sys_get_temp_dir(), 'svg');
    file_put_contents($chemin, $svg);
    expect(app(ExtracteurPalette::class)->depuisFichier($chemin, 'image/svg+xml')['proposition']['primaire'])->toBe('#7C3AED');
});

it('nettoie un SVG dangereux', function () {
    $propre = app(NettoyeurSvg::class)->nettoyer('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><rect fill="#123456" onclick="x()"/></a><foreignObject><div/></foreignObject><image href="https://evil.test/x.png"/></svg>');

    expect($propre)->not->toContain('script')->not->toContain('onload')->not->toContain('onclick')
        ->not->toContain('javascript')->not->toContain('foreignObject')->not->toContain('evil.test')->toContain('#123456');
    expect(app(NettoyeurSvg::class)->nettoyer('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>'))->toBeNull()
        ->and(app(NettoyeurSvg::class)->nettoyer('<html><body/></html>'))->toBeNull();
});

it('téléverse le logo, retire le fond uni, propose et applique la charte', function () {
    $this->actingAs(userWithRole(Role::Admin));

    $page = Livewire::test(CharteEdit::class)
        ->set('fichierLogo', UploadedFile::fake()->createWithContent('logo.png', (string) file_get_contents($this->logo)))
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success')
        ->assertSet('primaire', '#1060D8')
        ->assertSet('accent', '#F0E008')
        ->assertSee('basse résolution');

    $centre = Centre::current();
    expect($centre->logo)->toStartWith('marque/logo-')->toEndWith('.png');
    $image = imagecreatefromstring(Storage::disk('local')->get($centre->logo));
    expect((imagecolorat($image, 0, 0) >> 24) & 0x7F)->toBe(127); // coin transparent

    $page->call('appliquer')->assertRedirect(route('charte.edit'));
    expect(Centre::current()->charte)->toEqual(['primaire' => '#1060D8', 'secondaire' => '#1C3868', 'accent' => '#F0E008'])
        ->and(Charte::css())->toContain('--color-primary-600:#1060D8')->toContain('--color-accent-400:#F0E008');

    $this->get(route('dashboard'))->assertOk()->assertSee('--color-primary-600:#1060D8', false)->assertSee(route('marque.logo', ['variante' => 'logo']), false);

    Livewire::test(CharteEdit::class)->call('origine')->call('appliquer');
    expect(Centre::current()->charte)->toBeNull()->and(Charte::css())->toBe('');
});

it('refuse un fichier qui n’est pas une image', function () {
    $this->actingAs(userWithRole(Role::Admin));

    Livewire::test(CharteEdit::class)
        ->set('fichierLogo', UploadedFile::fake()->createWithContent('logo.png', 'pas une image'))
        ->assertHasErrors('fichierLogo');
    expect(Centre::current()->logo)->toBeNull();

    Livewire::test(CharteEdit::class)
        ->set('primaire', 'bleu')
        ->call('appliquer')
        ->assertHasErrors('primaire');
});

it('sert le logo avec une politique de sécurité stricte', function () {
    $this->get('/marque/logo')->assertNotFound();
    app(Marque::class)->enregistrer(UploadedFile::fake()->createWithContent('l.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="#1060D8" width="10" height="10"/></svg>'), 'logo');

    $this->get(route('marque.logo', ['variante' => 'logo']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
    $this->get('/marque/autre')->assertNotFound();
});

it('place le logo et les couleurs de la charte sur les documents', function () {
    app(Marque::class)->enregistrer(UploadedFile::fake()->createWithContent('logo.png', (string) file_get_contents($this->logo)), 'logo');
    Centre::current()->update(['charte' => ['primaire' => '#1060D8', 'secondaire' => '#1C3868', 'accent' => '#F0E008']]);
    $this->actingAs(userWithRole(Role::Admin));
    $facture = factureAbonnement();

    $html = view('documents.piece', ['doc' => Documents::facture($facture, ModeleFacture::Moderne)])->render();
    expect($html)->toContain('data:image/png;base64,')->toContain('background: #1060D8');

    $this->get(route('factures.download', [$facture, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');

    $word = app(WordPiece::class)->construire(Documents::facture($facture, ModeleFacture::Classique));
    $chemin = tempnam(sys_get_temp_dir(), 'docx');
    IOFactory::createWriter($word, 'Word2007')->save($chemin);
    $zip = new ZipArchive;
    $zip->open($chemin);
    expect(collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->filter(fn ($n) => str_starts_with((string) $n, 'word/media/'))->count())->toBe(1);
    $zip->close();
});

it('réserve la charte à l’admin', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('charte.edit'))->assertForbidden();
    $this->actingAs(userWithRole(Role::Admin));
    $this->get(route('charte.edit'))->assertOk()->assertSee('Logo et charte');
});
