<?php

use App\Actions\Clients\CreerClient;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Enums\StatutLigneReleve;
use App\Exports\EtatFacturationExport;
use App\Models\Bureau;
use App\Models\Formule;
use App\Services\Rapprochement\LecteurReleve;
use App\Services\Rapprochement\Rapprochement;
use App\Services\Tresorerie;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
| Critère d'acceptation : créer un client avec un bureau, facturer le mois, enregistrer un
| chèque, importer le relevé, voir la facture payée et le chèque rapproché, exporter l'état.
*/
it('fait le parcours complet de bout en bout', function () {
    $this->travelTo(CarbonImmutable::parse('2027-05-03 09:00'));
    $this->actingAs(userWithRole(Role::Admin));

    // 1. Client avec bureau.
    $formule = Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 950_000, 'reserve_bureau' => true]);
    $bureau = Bureau::factory()->create(['intitule' => 'Bureau 12']);
    $client = app(CreerClient::class)->handle(
        ['raison_sociale' => 'Carthage Legal', 'contact' => 'Leila Trabelsi', 'identifiant_fiscal' => '1234567/A/M/000', 'email' => 'contact@carthage-legal.tn'],
        ['formule_id' => $formule->id, 'date_debut' => '2027-05-01', 'date_fin' => '2028-04-30', 'bureau_id' => $bureau->id],
    );
    expect($client->compte_comptable)->toStartWith('411')
        ->and($bureau->occupations()->where('client_id', $client->id)->exists())->toBeTrue();

    // 2. Facturation du mois : une seule facture d'abonnement.
    $resultat = app(FacturerAbonnements::class)->handle(CarbonImmutable::today(), $client);
    $facture = $resultat['creees']->sole();
    expect($facture->net->millimes)->toBe(1_131_500)
        ->and(app(FacturerAbonnements::class)->handle(CarbonImmutable::today(), $client)['creees'])->toBeEmpty();

    // 3. Chèque reçu à l'accueil.
    $cheque = app(EnregistrerReglement::class)->handle($facture, [
        'date' => CarbonImmutable::today(), 'mode' => ModeReglement::Cheque,
        'montant' => Money::parse('1131,500'), 'numero' => '7788', 'banque' => 'Attijari',
    ]);
    expect($facture->fresh()->statut)->toBe(StatutFacture::Payee)
        ->and(app(Tresorerie::class)->aEncaisser()->pluck('id')->all())->toBe([$cheque->id]);

    // 4. Relevé bancaire : le chèque apparaît crédité (numéro avec zéros de tête).
    $lecture = app(LecteurReleve::class)->lireCollage("08/05/2027;REMISE CHQ 0007788;1131,500;0007788;{$client->compte_comptable}");
    $releve = app(Rapprochement::class)->importer($lecture, 'Relevé mai', 'collage');

    expect($releve->lignes->sole()->statut)->toBe(StatutLigneReleve::Rapprochee)
        ->and($cheque->fresh()->rapproche_le->toDateString())->toBe('2027-05-08')
        ->and($facture->reglements()->count())->toBe(1)
        ->and(app(Tresorerie::class)->aEncaisser()->count())->toBe(0);

    // 5. État de facturation : facture payée, rien à encaisser.
    $chemin = tempnam(sys_get_temp_dir(), 'cw-').'.xlsx';
    file_put_contents($chemin, Excel::raw(new EtatFacturationExport(CarbonImmutable::parse('2027-05-01'), CarbonImmutable::parse('2027-05-31')), ExcelFormat::XLSX));
    $feuille = IOFactory::load($chemin)->getSheetByName('Factures');
    $ligne = $feuille->rangeToArray('A2:O2', null, false, false)[0];

    expect($ligne[0])->toBe($facture->numero)
        ->and($ligne)->toContain('Carthage Legal', $client->compte_comptable, 'Payée', 'Chèque')
        ->and($ligne[12])->toEqual(0);
});
