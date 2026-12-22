<?php

use App\Actions\Facturation\EnregistrerReglement;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutFacture;
use App\Enums\StatutLigneReleve;
use App\Exceptions\ReleveIllisible;
use App\Models\Client;
use App\Models\Facture;
use App\Models\Reglement;
use App\Models\ReleveImporte;
use App\Models\ReleveLigne;
use App\Services\Rapprochement\LecteurReleve;
use App\Services\Rapprochement\Rapprochement;
use App\Support\Money;
use Carbon\CarbonImmutable;

/*
| Rapprochement bancaire avec le relevé d'exemple tests/fixtures/releve-exemple.xlsx :
|  1. REMISE CHQ 0004521 (411001, 1 131,500)   → chèque déjà saisi n° 4521 : rapproché
|  2. VIR … FA-2026-0002 (411002, 108,100)     → Sahel Import, score 14
|  3. VERSEMENT ESPECES (411003, 50,000)       → Medina Design, compte seul : 4
|  4. Débit 15,500 ; 5. crédit du compte 706000 → écartés
|  6. EFFET 00012 NOVA (411004, 298,500)       → traite, Nova Digital : 9
|  7. copie de la ligne 2                       → doublon
|  8. VIR INCONNU (411999, 70,000)              → aucune proposition
*/

function clientCompte(string $nom, string $compte): Client
{
    return Client::factory()->create(['raison_sociale' => $nom, 'compte_comptable' => $compte]);
}

function factureDe(Client $client, int $prixHt): Facture
{
    return factureAbonnement($prixHt, ['client_id' => $client->id]);
}

function importerExemple(string $ext = 'xlsx'): ReleveImporte
{
    $lecture = app(LecteurReleve::class)->lireFichier(base_path("tests/fixtures/releve-exemple.$ext"), $ext);

    return app(Rapprochement::class)->importer($lecture, "releve-exemple.$ext", $ext);
}

function ligneN(ReleveImporte $releve, string $libelle, int $occurrence = 0): ReleveLigne
{
    return $releve->lignes()->where('libelle', 'like', $libelle.'%')->get()[$occurrence];
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00'));
    $this->actingAs(userWithRole(Role::Comptable));

    $this->atlas = factureDe(clientCompte('Atlas Conseil', '411001'), 950_000);   // FA-2026-0001 : 1 131,500
    $this->sahel = factureDe(clientCompte('Sahel Import', '411002'), 90_000);     // FA-2026-0002 : 108,100
    $this->medina = factureDe(clientCompte('Medina Design', '411003'), 250_000);  // FA-2026-0003 : 298,500
    $this->nova = factureDe(clientCompte('Nova Digital', '411004'), 250_000);     // FA-2026-0004 : 298,500

    // Chèque reçu à l'accueil, pas encore encaissé (n° saisi sans les zéros de tête).
    $this->cheque = app(EnregistrerReglement::class)->handle($this->atlas, [
        'date' => CarbonImmutable::parse('2026-12-02'), 'mode' => ModeReglement::Cheque,
        'montant' => Money::parse('1131,500'), 'numero' => '4521', 'banque' => 'BIAT',
    ]);
});

it('lit le relevé : crédits des comptes 411 seulement, débits et autres comptes comptés', function () {
    $releve = importerExemple();

    expect($this->atlas->numero)->toBe('FA-2026-0001')
        ->and($this->sahel->numero)->toBe('FA-2026-0002')
        ->and($releve->lignes_lues)->toBe(8)
        ->and($releve->ignorees_debit)->toBe(1)
        ->and($releve->ignorees_compte)->toBe(1)
        ->and($releve->lignes()->count())->toBe(6)
        ->and($releve->du->toDateString())->toBe('2026-12-05')
        ->and($releve->au->toDateString())->toBe('2026-12-11')
        ->and($releve->lignes->pluck('compte')->all())->each->toStartWith('411');
});

it('rapproche le chèque déjà saisi sans créer de règlement (zéros de tête ignorés)', function () {
    $releve = importerExemple();
    $ligne = ligneN($releve, 'REMISE CHQ');

    expect($ligne->statut)->toBe(StatutLigneReleve::Rapprochee)
        ->and($ligne->mode)->toBe(ModeReglement::Cheque)
        ->and($ligne->reglement_id)->toBe($this->cheque->id)
        ->and($this->cheque->fresh()->rapproche_le->toDateString())->toBe('2026-12-05')
        ->and(Reglement::query()->count())->toBe(1);
});

it('ne rapproche pas un chèque de même numéro mais de montant différent', function () {
    $this->cheque->update(['montant' => Money::parse('1000')]);
    $releve = importerExemple();

    expect(ligneN($releve, 'REMISE CHQ')->statut)->toBe(StatutLigneReleve::ATraiter)
        ->and($this->cheque->fresh()->rapproche_le)->toBeNull();
});

it('détecte le mode d’après le libellé', function (string $libelle, ModeReglement $mode) {
    expect(Rapprochement::mode($libelle))->toBe($mode);
})->with([
    ['REMISE CHQ 0004521', ModeReglement::Cheque],
    ['Remise de chèque n° 12', ModeReglement::Cheque],
    ['REMISE CHEQUES', ModeReglement::Cheque],
    ['EFFET 00012 NOVA', ModeReglement::Traite],
    ['Encaissement traite', ModeReglement::Traite],
    ['VIR RECU SAHEL', ModeReglement::Virement],
    ['VERSEMENT ESPECES', ModeReglement::Virement],
    ['CHQUAREF TELECOM', ModeReglement::Virement],
]);

it('propose la facture la plus probable avec le détail du score', function () {
    $releve = importerExemple();

    $sahel = ligneN($releve, 'VIR RECU SAHEL');
    expect($sahel->facture_id)->toBe($this->sahel->id)
        ->and($sahel->score)->toBe(14)
        ->and($sahel->raisons)->toEqualCanonicalizing(['numero', 'compte', 'montant', 'nom']);

    $medina = ligneN($releve, 'VERSEMENT ESPECES');
    expect($medina->facture_id)->toBe($this->medina->id)->and($medina->score)->toBe(4)->and($medina->raisons)->toBe(['compte']);

    $nova = ligneN($releve, 'EFFET 00012');
    expect($nova->mode)->toBe(ModeReglement::Traite)
        ->and($nova->facture_id)->toBe($this->nova->id)
        ->and($nova->score)->toBe(9);

    $inconnu = ligneN($releve, 'VIR INCONNU');
    expect($inconnu->statut)->toBe(StatutLigneReleve::ATraiter)->and($inconnu->facture_id)->toBeNull();
});

it('limite la recherche aux factures du client dont le compte figure sur la ligne', function () {
    $ligne = new ReleveLigne([
        'libelle' => 'VIR NOVA DIGITAL FA-2026-0004', 'compte' => '411003', 'montant' => Money::parse('20'),
        'mode' => ModeReglement::Virement, 'date_operation' => today(),
    ]);

    $s = app(Rapprochement::class)->suggerer($ligne);
    expect($s?->facture->id)->toBe($this->medina->id)->and($s?->score)->toBe(4);
});

it('applique le seuil de 3 points et le plafond du reste', function () {
    $r = app(Rapprochement::class);
    $ligne = fn (string $libelle, string $montant) => new ReleveLigne([
        'libelle' => $libelle, 'compte' => null, 'montant' => Money::parse($montant),
        'mode' => ModeReglement::Virement, 'date_operation' => today(),
    ]);

    // Nom seul : 2 points, sous le seuil.
    expect($r->suggerer($ligne('VIR SAHEL', '10')))->toBeNull();
    // Montant égal au reste : 3 points, retenu.
    expect($r->suggerer($ligne('VIR DIVERS', '108,100'))?->facture->id)->toBe($this->sahel->id);
    // Nom + montant : 5 points ; la facture Nova à égalité de montant passe derrière.
    expect($r->suggerer($ligne('VIR NOVA DIGITAL', '298,500'))?->facture->id)->toBe($this->nova->id);
    // Numéro de facture, mais montant supérieur au reste : écartée.
    expect($r->suggerer($ligne('VIR FA-2026-0002', '500')))->toBeNull();
    // Le numéro sans tirets est reconnu.
    expect($r->suggerer($ligne('VIR REF FA20260003', '10'))?->facture->id)->toBe($this->medina->id);
});

it('signale les doublons, dans le fichier comme d’un import à l’autre', function () {
    $releve = importerExemple();
    $sahel = $releve->lignes()->where('libelle', 'like', 'VIR RECU SAHEL%')->get();
    expect($sahel->pluck('statut')->all())->toBe([StatutLigneReleve::ATraiter, StatutLigneReleve::Doublon]);

    $encore = importerExemple('csv');
    expect($encore->lignes->pluck('statut')->unique()->all())->toBe([StatutLigneReleve::Doublon]);
});

it('valide les suggestions : règlements avec le mode détecté, la date du relevé, encaissés', function () {
    $releve = importerExemple();
    $resultat = app(Rapprochement::class)->validerSuggestions($releve);

    expect($resultat)->toBe(['validees' => 3, 'echecs' => 0]);

    $sahel = $this->sahel->fresh();
    expect($sahel->statut)->toBe(StatutFacture::Payee);
    $r = $sahel->reglements->first();
    expect($r->mode)->toBe(ModeReglement::Virement)
        ->and($r->date->toDateString())->toBe('2026-12-06')
        ->and($r->source)->toBe('releve')
        ->and($r->rapproche_le->toDateString())->toBe('2026-12-06');

    $traite = $this->nova->fresh()->reglements->first();
    expect($traite->mode)->toBe(ModeReglement::Traite)->and($traite->numero)->toBe('12')
        ->and($this->nova->fresh()->statut)->toBe(StatutFacture::Payee);

    expect($this->medina->fresh()->statut)->toBe(StatutFacture::Partiel)
        ->and($this->medina->fresh()->reste()->millimes)->toBe(248_500)
        ->and($releve->compteurs())->toMatchArray(['a_traiter' => 1, 'validee' => 3, 'rapprochee' => 1, 'doublon' => 1]);
});

it('laisse changer la facture proposée, puis refuse un montant supérieur au reste', function () {
    $releve = importerExemple();
    $r = app(Rapprochement::class);
    $ligne = ligneN($releve, 'VIR INCONNU');

    $r->choisir($ligne, $this->medina->id);
    $reglement = $r->valider($ligne->fresh());
    expect($reglement->facture_id)->toBe($this->medina->id)
        ->and($ligne->fresh()->statut)->toBe(StatutLigneReleve::Validee)
        ->and($ligne->fresh()->score)->toBeNull();

    $sahel = ligneN($releve, 'VIR RECU SAHEL');
    $this->sahel->reglements()->create(['date' => today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('100')]);
    $this->sahel->recalculer();
    expect(fn () => $r->valider($sahel))->toThrow(DomainException::class, 'reste');
    expect($sahel->fresh()->statut)->toBe(StatutLigneReleve::ATraiter);
    expect(fn () => $r->choisir($sahel, $this->sahel->id))->toThrow(DomainException::class);
});

it('ignore une ligne et la remet à traiter', function () {
    $releve = importerExemple();
    $r = app(Rapprochement::class);
    $ligne = ligneN($releve, 'VIR INCONNU');

    $r->ignorer($ligne);
    expect($ligne->fresh()->statut)->toBe(StatutLigneReleve::Ignoree);
    $r->retablir($ligne->fresh());
    expect($ligne->fresh()->statut)->toBe(StatutLigneReleve::ATraiter);
    expect(fn () => $r->retablir(ligneN($releve, 'REMISE CHQ')))->toThrow(DomainException::class);
});

it('lit des lignes collées « date;libellé;montant »', function () {
    $lecture = app(LecteurReleve::class)->lireCollage(<<<'TXT'
        06/12/2026;VIR SAHEL IMPORT FA-2026-0002;108,100
        07/12/2026;FRAIS;-12,000

        2026-12-08;REMISE CHQ;298,5;0000077;411003
        TXT);

    expect($lecture->lignesLues)->toBe(3)
        ->and($lecture->ignoreesDebit)->toBe(1)
        ->and($lecture->lignes)->toHaveCount(2)
        ->and($lecture->lignes[1]->reference)->toBe('0000077')
        ->and($lecture->lignes[1]->compte)->toBe('411003')
        ->and($lecture->lignes[1]->montant->millimes)->toBe(298_500);

    expect(fn () => app(LecteurReleve::class)->lireCollage('06/12/2026;sans montant'))->toThrow(ReleveIllisible::class);
    expect(fn () => app(LecteurReleve::class)->lireCollage('32/13/2026;X;10'))->toThrow(ReleveIllisible::class, 'date');
});

it('refuse un fichier sans les colonnes attendues', function () {
    $chemin = tempnam(sys_get_temp_dir(), 'rel').'.csv';
    file_put_contents($chemin, "Date;Montant\n01/12/2026;10\n");

    expect(fn () => app(LecteurReleve::class)->lireFichier($chemin, 'csv'))->toThrow(ReleveIllisible::class, 'Colonnes');
    @unlink($chemin);
});
