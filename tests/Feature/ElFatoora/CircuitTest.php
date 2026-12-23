<?php

use App\Actions\Facturation\EditerFacture;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutElFatoora;
use App\Models\Centre;
use App\Models\Client;
use App\Models\FactureElectronique;
use App\Services\ElFatoora\Canal\CanalWebService;
use App\Services\ElFatoora\Canal\ResultatTtn;
use App\Services\ElFatoora\ElFatoora;
use App\Services\ElFatoora\Signature\Certificat;
use App\Services\ElFatoora\Signature\XadesSignataire;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['citywork.elfatoora.actif' => true, 'citywork.elfatoora.mode' => 'simulation']);
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Admin));
    Centre::current()->update(['matricule_fiscal' => '1234567/A/B/M/000']);
    $this->atlas = Client::factory()->create(['identifiant_fiscal' => '7654321/B/A/M/000', 'raison_sociale' => 'Atlas Conseil']);
});

it('simulation : la facture émise est signée, déposée et validée avec référence et QR code', function () {
    $f = factureAbonnement(950_000, ['client_id' => $this->atlas->id]);
    $suivi = $f->electronique()->firstOrFail();

    expect($suivi->statut)->toBe(StatutElFatoora::Validee)
        ->and($suivi->mode)->toBe('simulation')
        ->and($suivi->reference_ttn)->toMatch('/^9\d{26}$/')
        ->and(base64_decode((string) $suivi->qr_code))->toStartWith("\x89PNG")
        ->and($suivi->xml)->toContain('<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#" Id="SigFrs">')
        ->toContain('<xades:Identifier Qualifier="OIDAsURN">urn:2.16.788.1.2.1.3</xades:Identifier>')
        ->and(app(XadesSignataire::class)->verifier((string) $suivi->xml))->toBe([])
        // La signature fournisseur reste valide après l'ajout de RefTtnVal par TTN.
        ->and(app(XadesSignataire::class)->verifier((string) $suivi->xml_ttn))->toBe([])
        ->and($suivi->xml_ttn)->toContain('<ReferenceTTN refID="I-88">'.$suivi->reference_ttn.'</ReferenceTTN>');

    // Avoir : transmis lui aussi, avec la référence de la facture et sa référence TTN.
    $avoir = app(EmettreAvoir::class)->handle($f, 'Erreur de formule');
    $sa = $avoir->electronique()->firstOrFail();
    expect($sa->statut)->toBe(StatutElFatoora::Validee)
        ->and($sa->xml)->toContain('<Reference refID="I-89">'.$f->numero.'</Reference>')
        ->toContain('<Reference refID="I-88">'.$suivi->reference_ttn.'</Reference>');
});

it('ne transmet pas un mémoire, mais la facture éditée depuis le mémoire', function () {
    Centre::current()->update(['facturation_memoire' => true]);
    $m = factureAbonnement(90_000, ['client_id' => $this->atlas->id]);
    expect($m->electronique()->exists())->toBeFalse();

    app(EnregistrerReglement::class)->handle($m, ['mode' => ModeReglement::Especes, 'date' => CarbonImmutable::today(), 'montant' => Money::parse('10')]);
    $f = app(EditerFacture::class)->handle($m->fresh());
    expect($f->electronique()->firstOrFail()->statut)->toBe(StatutElFatoora::Validee)
        ->and($f->electronique->numero)->toBe($f->numero);
});

it('bloque une pièce incomplète puis l’envoie une fois la fiche client corrigée', function () {
    $passager = Client::factory()->create(['identifiant_fiscal' => null, 'raison_sociale' => 'Hamza Riahi']);
    $f = factureAbonnement(90_000, ['client_id' => $passager->id]);
    $suivi = $f->electronique()->firstOrFail();
    expect($suivi->statut)->toBe(StatutElFatoora::ACompleter)
        ->and($suivi->erreurs)->toBe(['Hamza Riahi n’a ni matricule fiscal ni CIN valide : complétez sa fiche.']);

    $passager->update(['identifiant_fiscal' => '09876543']);
    $suivi = app(ElFatoora::class)->envoyer($suivi);
    expect($suivi->statut)->toBe(StatutElFatoora::Validee)
        ->and($suivi->xml)->toContain('<MessageRecieverIdentifier type="I-02">09876543</MessageRecieverIdentifier>')
        ->toContain('<PartnerName nameType="Physical">Hamza Riahi</PartnerName>');
});

it('test TTN sans certificat : à signer, import du XML signé à la clé, dépôt et consultation', function () {
    config(['citywork.elfatoora.mode' => 'test', 'citywork.elfatoora.certificat' => null]);
    $faux = new class extends CanalWebService
    {
        public array $deposes = [];

        public function deposer(FactureElectronique $piece, string $xmlSigne): string
        {
            $this->deposes[] = $xmlSigne;

            return '4242';
        }

        public function consulter(FactureElectronique $piece): ?ResultatTtn
        {
            return new ResultatTtn(true, '073620200053562920196810312', CarbonImmutable::parse('2027-03-10 10:05'), 'iVBORw0KGgo=');
        }
    };
    app()->instance(CanalWebService::class, $faux);

    $f = factureAbonnement(90_000, ['client_id' => $this->atlas->id]);
    $suivi = $f->electronique()->firstOrFail();
    // Hors simulation, l'envoi passe par la file (synchrone en test) ; sans certificat : à signer.
    expect($suivi->statut)->toBe(StatutElFatoora::ASigner)
        ->and($suivi->xml)->not->toContain('ds:Signature');

    // Fichier non signé ou d'une autre pièce : refusé.
    expect(fn () => app(ElFatoora::class)->importerSigne($suivi, (string) $suivi->xml))->toThrow(DomainException::class, 'signature SigFrs absente');

    $signe = app(XadesSignataire::class)->signer((string) $suivi->xml, Certificat::simulation()); // « clé USB »
    $suivi = app(ElFatoora::class)->importerSigne($suivi, $signe);
    expect($suivi->statut)->toBe(StatutElFatoora::Envoyee)->and($suivi->id_depot)->toBe('4242')
        ->and($faux->deposes)->toBe([$signe]);

    $this->artisan('citywork:elfatoora')->assertSuccessful();
    expect($suivi->fresh()->statut)->toBe(StatutElFatoora::Validee)
        ->and($suivi->fresh()->reference_ttn)->toBe('073620200053562920196810312');
});

it('lit une réponse TTN réelle (RefTtnVal dans l’ordre des réponses TTN)', function () {
    $xml = '<TEIF><InvoiceHeader/><RefTtnVal><ReferenceTTN refID="I-88">073620200053562920196810312</ReferenceTTN><ReferenceDate><DateText format="ddMMyyHHmm" functionCode="I-37">1609201239</DateText></ReferenceDate><ReferenceCEV>iVBO RW0K</ReferenceCEV></RefTtnVal></TEIF>';
    $r = ResultatTtn::depuisXmlValide($xml);

    expect($r->valide)->toBeTrue()->and($r->reference)->toBe('073620200053562920196810312')
        ->and($r->date?->format('d/m/Y H:i'))->toBe('16/09/2020 12:39')->and($r->qr)->toBe('iVBORW0K');
});
