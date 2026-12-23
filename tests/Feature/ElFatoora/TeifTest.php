<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Enums\Role;
use App\Models\Centre;
use App\Models\Client;
use App\Services\ElFatoora\Identifiant;
use App\Services\ElFatoora\TeifBuilder;
use App\Services\ElFatoora\TeifIncomplet;
use App\Services\ElFatoora\ValidateurTeif;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs(userWithRole(Role::Admin));
    Centre::current()->update(['matricule_fiscal' => '1234567/A/B/M/000', 'adresse' => 'Rue du Lac Malaren, 1053 Tunis', 'telephone' => '+216 71 000 000', 'email' => 'contact@citywork.tn',
        'infos' => [['cle' => 'RIB', 'valeur' => 'TN59 1000 6035 1835 9847 8831']]]);
});

it('normalise et contrôle les identifiants', function () {
    expect(Identifiant::matricule('1234567/a/b/m/000')?->valeur)->toBe('1234567ABM000')
        ->and(Identifiant::matricule('1234567/A/M/000'))->toBeNull()
        ->and(Identifiant::matricule('1234567I'))->toBeNull()
        ->and(Identifiant::client('09876543')?->type)->toBe('I-02')
        ->and(Identifiant::client('123456789')?->type)->toBe('I-03')
        ->and(Identifiant::client('ABC'))->toBeNull()
        ->and(TeifBuilder::taux(1900))->toBe('19')->and(TeifBuilder::taux(1950))->toBe('19.5');
});

it('produit un TEIF conforme au schéma pour une facture et son avoir', function () {
    $f = factureAbonnement(950_000, ['client_id' => Client::factory()->create(['identifiant_fiscal' => '7654321/B/A/M/000', 'raison_sociale' => 'Atlas Conseil'])->id]);
    $xml = app(TeifBuilder::class)->facture($f);

    expect(app(ValidateurTeif::class)->erreurs($xml))->toBe([])
        ->and(trim(substr($xml, (int) strpos($xml, '<TEIF'))))->not->toContain("\n") // pas d'indentation
        ->and($xml)->toContain('<MessageSenderIdentifier type="I-01">1234567ABM000</MessageSenderIdentifier>')
        ->toContain('<MessageRecieverIdentifier type="I-01">7654321BAM000</MessageRecieverIdentifier>')
        ->toContain('<DocumentType code="I-11">Facture</DocumentType>')
        ->toContain('<DateText format="ddMMyy" functionCode="I-31">100327</DateText>')
        ->toContain('<Moa amountTypeCode="I-180" currencyCodeList="ISO_4217"><Amount currencyIdentifier="TND">1131.500</Amount><AmountDescription lang="fr">MILLE CENT TRENTE ET UN DINARS ET CINQ CENTS MILLIMES</AmountDescription>')
        ->toContain('<TaxTypeName code="I-1601">Droit de timbre</TaxTypeName>')
        ->toContain('<Amount currencyIdentifier="TND">180.500</Amount>')
        ->toContain('TN59 1000 6035 1835 9847 8831');

    $avoir = app(EmettreAvoir::class)->handle($f, 'Erreur');
    $xmlAvoir = app(TeifBuilder::class)->avoir($avoir);
    expect(app(ValidateurTeif::class)->erreurs($xmlAvoir))->toBe([])
        ->and($xmlAvoir)->toContain('<DocumentType code="I-12">Facture d\'avoir</DocumentType>')
        ->toContain('<Reference refID="I-89">'.$f->numero.'</Reference>');
});

it('signale les données manquantes', function () {
    Centre::current()->update(['matricule_fiscal' => '1234567/A/M/000']);
    $f = factureAbonnement(90_000, ['client_id' => Client::factory()->create(['identifiant_fiscal' => null, 'raison_sociale' => 'Hamza Riahi'])->id]);

    expect(fn () => app(TeifBuilder::class)->facture($f))->toThrow(function (TeifIncomplet $e) {
        expect($e->problemes)->toHaveCount(2)
            ->and($e->problemes[1])->toBe('Hamza Riahi n’a ni matricule fiscal ni CIN valide : complétez sa fiche.');
    });
});
