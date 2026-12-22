<?php

use App\Enums\Role;
use App\Livewire\Contrats\ContratIndex;
use App\Livewire\Signatures\SignerContrat;
use App\Mail\CodeSignatureMail;
use App\Mail\ContratASignerMail;
use App\Mail\ContratSigneMail;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\SignatureContrat;
use App\Services\SignaturesContrats;
use App\Support\ImageSignature;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** PNG d'une signature (trait épais), en data URI. */
function signaturePng(): string
{
    $img = imagecreatetruecolor(600, 200);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));
    imagesetthickness($img, 6);
    imageline($img, 40, 150, 560, 40, (int) imagecolorallocate($img, 20, 30, 70));
    imageline($img, 60, 60, 300, 170, (int) imagecolorallocate($img, 20, 30, 70));
    ob_start();
    imagepng($img);

    return ImageSignature::dataUri((string) ob_get_clean());
}

/** Code envoyé par e-mail (capturé par Mail::fake). */
function codeEnvoye(): string
{
    $code = null;
    Mail::assertSent(CodeSignatureMail::class, function (CodeSignatureMail $m) use (&$code) {
        $code = $m->code;

        return true;
    });

    return (string) $code;
}

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->service = app(SignaturesContrats::class);
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'contact' => 'Sami Ben Ali', 'email' => 'sami@atlas.tn']);
    $this->contrat = Contrat::factory()->create(['client_id' => $this->client->id]);
});

it('envoie un lien personnel : jeton haché, texte figé, ancienne demande annulée', function () {
    [$premiere] = $this->service->envoyer($this->contrat);
    [$s, $jeton] = $this->service->envoyer($this->contrat);

    expect($premiere->fresh()->statut)->toBe(SignatureContrat::ANNULEE)
        ->and($s->statut)->toBe(SignatureContrat::ENVOYEE)
        ->and($s->token_hash)->toBe(hash('sha256', $jeton))->not->toContain($jeton)
        ->and($s->document_hash)->toBe(hash('sha256', $s->document_html))
        ->and($s->expire_le->toDateString())->toBe('2027-03-24')
        ->and($s->acte['client']['raison_sociale'])->toBe('Atlas Conseil');
    Mail::assertSent(ContratASignerMail::class, fn ($m) => $m->hasTo('sami@atlas.tn') && str_contains($m->lien, $jeton));

    // Le texte reste figé même si la fiche client change ensuite.
    $this->client->update(['raison_sociale' => 'Atlas Groupe']);
    expect($s->fresh()->acte['client']['raison_sociale'])->toBe('Atlas Conseil');
});

it('signe par le lien public : code, signature, PDF scellé, e-mail au client et au centre', function () {
    Centre::current()->update(['email' => 'contact@citywork.tn']);
    [$s, $jeton] = $this->service->envoyer($this->contrat);
    auth()->logout();

    $this->get(route('signature.show', $jeton))->assertOk()->assertSee($s->acte['title'])->assertSee($s->document_hash);

    $page = Livewire::test(SignerContrat::class, ['jeton' => $jeton])
        ->set('nom', 'Sami Ben Ali')->set('qualite', 'Gérant')
        ->call('envoyerCode')->assertHasErrors('consentement')
        ->set('consentement', true)->call('envoyerCode')->assertHasNoErrors()->assertSet('codeEnvoye', true);

    $page->set('code', codeEnvoye())->set('image', signaturePng())->call('signer')->assertHasNoErrors();

    $s->refresh();
    expect($s->statut)->toBe(SignatureContrat::SIGNEE)
        ->and($s->signataire_nom)->toBe('Sami Ben Ali')
        ->and($s->signataire_qualite)->toBe('Gérant')
        ->and($s->code_hash)->toBeNull()
        ->and(collect($s->journal)->pluck('evenement')->all())->toBe(['envoyee', 'ouverte', 'code_envoye', 'code_valide', 'signee']);
    Storage::disk('local')->assertExists([$s->signature_chemin, $s->pdf_chemin]);
    $pdf = Storage::disk('local')->get($s->pdf_chemin);
    expect($pdf)->toStartWith('%PDF')->and(hash('sha256', $pdf))->toBe($s->pdf_hash);
    Mail::assertSent(ContratSigneMail::class, fn ($m) => $m->hasTo('sami@atlas.tn') && $m->hasCc('contact@citywork.tn'));

    // Téléchargement par le lien, puis page « déjà signé ».
    $this->get(route('signature.pdf', $jeton))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('signature.show', $jeton))->assertOk()->assertSee('Contrat signé');
    expect(fn () => $this->service->envoyer($this->contrat))->toThrow(DomainException::class, 'déjà signé');
});

it('limite les codes : erreurs comptées, blocage après 5 essais, expiration et délai de renvoi', function () {
    [$s] = $this->service->envoyer($this->contrat);
    $this->service->envoyerCode($s, '10.0.0.1');
    expect(fn () => $this->service->envoyerCode($s->fresh(), null))->toThrow(DomainException::class, 'Patientez');
    $bon = codeEnvoye();
    $mauvais = $bon === '000000' ? '111111' : '000000';
    $donnees = ['nom' => 'Sami', 'code' => $mauvais, 'image' => signaturePng(), 'mode' => 'trace'];

    expect(fn () => $this->service->signer($s->fresh(), $donnees))->toThrow(DomainException::class, 'reste 4 essais');
    foreach (range(1, 4) as $i) {
        try {
            $this->service->signer($s->fresh(), $donnees);
        } catch (DomainException) {
        }
    }
    expect($s->fresh()->code_tentatives)->toBe(5)
        ->and(fn () => $this->service->signer($s->fresh(), [...$donnees, 'code' => $bon]))->toThrow(DomainException::class, 'Trop d’essais');

    // Nouveau code après le délai ; il expire au bout de 10 minutes.
    $this->travel(2)->minutes();
    Mail::fake();
    $this->service->envoyerCode($s->fresh(), null);
    $nouveau = codeEnvoye();
    $this->travel(11)->minutes();
    expect(fn () => $this->service->signer($s->fresh(), [...$donnees, 'code' => $nouveau]))->toThrow(DomainException::class, 'expiré')
        ->and($s->fresh()->statut)->toBe(SignatureContrat::ENVOYEE);
});

it('refuse un lien expiré, annulé ou inconnu et une signature vide', function () {
    [$s, $jeton] = $this->service->envoyer($this->contrat);
    $this->service->envoyerCode($s, null);
    expect(fn () => $this->service->signer($s->fresh(), ['nom' => 'Sami', 'code' => codeEnvoye(), 'image' => 'data:image/png;base64,AAAA', 'mode' => 'trace']))
        ->toThrow(InvalidArgumentException::class);

    $this->travel(15)->days();
    auth()->logout();
    $this->get(route('signature.show', $jeton))->assertOk()->assertSee('Lien expiré');
    $this->get('/signature/'.str_repeat('a', 48))->assertNotFound();
    $this->get(route('signature.pdf', $jeton))->assertNotFound();

    // Un nouveau lien (relance) remplace l'ancien et prolonge la validité.
    $nouveau = $this->service->relancer($s->fresh());
    expect(SignatureContrat::parJeton($jeton))->toBeNull()
        ->and(SignatureContrat::parJeton($nouveau)?->estOuverte())->toBeTrue()
        ->and($s->fresh()->relances)->toBe(1);
    $this->service->annuler($s->fresh());
    $this->get(route('signature.show', $nouveau))->assertSee('Lien expiré');
});

it('appose la signature enregistrée du représentant sur le contrat signé', function () {
    $png = ImageSignature::normaliser(base64_decode(substr(signaturePng(), 22)), true);
    Storage::disk('local')->put('centre/signature-representant.png', $png);
    Centre::current()->update(['signature_representant' => 'centre/signature-representant.png', 'representant_legal' => 'Mme Leila Trabelsi']);
    [$s] = $this->service->envoyer($this->contrat);
    $this->service->envoyerCode($s, null);
    $signee = $this->service->signer($s->fresh(), ['nom' => 'Sami Ben Ali', 'code' => codeEnvoye(), 'image' => signaturePng(), 'mode' => 'saisie']);

    $html = view('documents.actes.contrat', [
        'acte' => $signee->acte,
        'signatures' => ['centre' => ['image' => ImageSignature::dataUri($png), 'le' => '10/03/2027'], 'client' => ['image' => signaturePng(), 'nom' => 'Sami Ben Ali', 'qualite' => null, 'le' => '10/03/2027']],
    ])->render();
    expect(substr_count($html, 'class="acte-signature"'))->toBe(2)
        ->and($html)->toContain('Signé électroniquement le 10/03/2027')
        ->and($signee->signature_mode)->toBe('saisie');
});

it('isole le portail : le client signe son contrat, jamais celui d’un autre', function () {
    $autre = Client::factory()->create(['email' => 'nova@nova.tn']);
    $contratAutre = Contrat::factory()->create(['client_id' => $autre->id]);
    [$sienne] = $this->service->envoyer($this->contrat);
    [$autreSig] = $this->service->envoyer($contratAutre);

    $this->actingAs(userWithRole(Role::Client, ['client_id' => $this->client->id]));
    $this->get(route('portal.home'))->assertOk()->assertSee('prêt à être signé')->assertSee(route('portal.signature', $sienne));
    $this->get(route('portal.signature', $sienne))->assertOk();
    $this->get(route('portal.signature', $autreSig))->assertNotFound();
    $this->get(route('portal.signature.pdf', $autreSig))->assertNotFound();
    expect(SignatureContrat::query()->count())->toBe(1);

    $this->service->envoyerCode($sienne, null);
    Livewire::test(SignerContrat::class, ['signature' => $sienne])
        ->set('nom', 'Sami Ben Ali')->set('consentement', true)
        ->set('codeEnvoye', true)->set('code', codeEnvoye())->set('image', signaturePng())
        ->call('signer')->assertHasNoErrors();
    $this->get(route('portal.signature.pdf', $sienne))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('réserve l’envoi aux gestionnaires de contrats et suit l’état dans la liste', function () {
    Livewire::test(ContratIndex::class)
        ->call('preparerSignature', $this->contrat->id)->assertSet('showSignatureModal', true)->assertSet('signatureEmail', 'sami@atlas.tn')
        ->set('signatureEmail', 'pas-un-email')->call('envoyerSignature')->assertHasErrors('signatureEmail')
        ->set('signatureEmail', 'direction@atlas.tn')->call('envoyerSignature')->assertHasNoErrors()
        ->assertSee('Envoyé, à signer');
    Mail::assertSent(ContratASignerMail::class, fn ($m) => $m->hasTo('direction@atlas.tn'));

    $this->actingAs(userWithRole(Role::Comptable));
    Livewire::test(ContratIndex::class)->call('preparerSignature', $this->contrat->id)->assertForbidden();
    $this->actingAs(userWithRole(Role::Accueil));
    $this->get(route('contrats.signature.pdf', $this->contrat))->assertForbidden();
});
