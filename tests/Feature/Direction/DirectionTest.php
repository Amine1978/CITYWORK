<?php

use App\Actions\Contrats\RenouvelerContrat;
use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EmettreFacture;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Activite;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\TypeFacture;
use App\Exports\DirectionExport;
use App\Livewire\Centre\EditCentre;
use App\Livewire\Direction\DirectionIndex;
use App\Mail\RapportDirectionMail;
use App\Models\Avoir;
use App\Models\Bureau;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\Objectif;
use App\Models\Occupation;
use App\Models\Prospect;
use App\Models\RapportEnvoi;
use App\Services\Direction\ChiffreAffaires;
use App\Services\Direction\Encours;
use App\Services\Direction\PeriodeDirection;
use App\Services\Direction\RapportDirection;
use App\Services\Direction\RevenuRecurrent;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->admin = userWithRole(Role::Admin);
    $this->actingAs($this->admin);
    $this->jour = fn (string $d) => CarbonImmutable::parse($d);
    /** Facture hors abonnement, émise à une date. */
    $this->vente = function (string $date, int $millimes, TypeFacture $type = TypeFacture::Services, ?Client $client = null, bool $memoire = false): Facture {
        $this->travelTo(CarbonImmutable::parse($date.' 10:00'));
        $f = app(EmettreFacture::class)->handle($client ?? Client::factory()->create(), $type,
            [['designation' => 'Vente', 'quantite' => 1, 'prix_unitaire' => Money::ofMillimes($millimes)]], [], $memoire);
        $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));

        return $f;
    };
    $this->contrat = fn (int $prix, string $du, string $au, array $plus = []) => Contrat::factory()->create(
        ['formule_id' => Formule::factory()->create(['prix' => $prix])->id, 'date_debut' => $du, 'date_fin' => $au] + $plus);
});

it('borne la période et la compare à la même date un an plus tôt', function () {
    $p = PeriodeDirection::pour(null, 'annee');
    expect($p->cle())->toBe('2027-03')->and($p->au->toDateString())->toBe('2027-03-10')->and($p->enCours())->toBeTrue()
        ->and($p->du()->toDateString())->toBe('2027-01-01')
        ->and(PeriodeDirection::pour('2027-09')->cle())->toBe('2027-03') // à venir
        ->and(PeriodeDirection::pour('n’importe', 'x')->vue)->toBe('annee')
        ->and(PeriodeDirection::pour('2027-02')->au->toDateString())->toBe('2027-02-28')
        ->and(PeriodeDirection::pour('2027-02', '12mois')->du()->toDateString())->toBe('2026-03-01')
        ->and(PeriodeDirection::unAnAvant(($this->jour)('2027-03-10'))->toDateString())->toBe('2026-03-10')
        ->and(PeriodeDirection::unAnAvant(($this->jour)('2025-02-28'))->toDateString())->toBe('2024-02-29');
});

it('calcule le CA HT sans mémoires ni factures annulées, avoirs partiels déduits à leur date', function () {
    ($this->vente)('2027-01-15', 100_000);
    $creditee = ($this->vente)('2027-02-10', 300_000);
    ($this->vente)('2027-03-05', 50_000, memoire: true);
    app(EmettreAvoir::class)->handle(($this->vente)('2027-03-02', 70_000), 'Erreur');
    ($this->vente)('2026-03-05', 40_000);
    ($this->vente)('2026-03-20', 999_000); // après la même date l'an dernier
    Avoir::query()->create(['numero' => 'AV-2027-0099', 'facture_id' => $creditee->id, 'date' => '2027-03-01', 'motif' => 'Sortie', 'partiel' => true,
        'taux_tva' => 1900, 'total_ht' => 120_000, 'tva' => 22_800, 'timbre' => 0, 'net' => 142_800, 'a_rembourser' => 0]);

    $ca = app(ChiffreAffaires::class);
    expect($ca->total(($this->jour)('2027-01-01'), ($this->jour)('2027-03-10'))->millimes)->toBe(280_000)
        ->and(array_slice($ca->parMois(2027), 0, 4))->toBe([100_000, 300_000, -120_000, 0])
        ->and($ca->memoiresEnAttente()['nombre'])->toBe(1)
        ->and($ca->memoiresEnAttente()['montant']->millimes)->toBe(50_000);

    $s = app(RapportDirection::class)->synthese(PeriodeDirection::pour('2027-03'));
    expect($s['mois']['n1']->millimes)->toBe(40_000)->and($s['mois']['evolution'])->toBe(-400.0)
        ->and($s['annee']['montant']->millimes)->toBe(280_000);
});

it('classe chaque ligne par activité et la répartition retombe sur le CA', function () {
    $bureau = Formule::factory()->avecBureau()->create(['nom' => 'Bureau privé', 'prix' => 500_000]);
    $domi = Formule::factory()->create(['nom' => 'Domiciliation', 'prix' => 90_000]);
    $c1 = Contrat::factory()->create(['formule_id' => $bureau->id]);
    $c1->services()->create(['designation' => 'Parking', 'quantite' => 2, 'prix_unitaire' => 30_000]);
    $facture = app(FacturerAbonnements::class)->facturer($c1, today());
    app(FacturerAbonnements::class)->facturer(Contrat::factory()->create(['formule_id' => $domi->id]), today());
    ($this->vente)('2027-03-03', 80_000, TypeFacture::Salle);
    ($this->vente)('2027-03-04', 150_000, TypeFacture::Carnet);

    expect($facture->lignes->pluck('activite')->all())->toBe([Activite::Bureaux, Activite::Services])
        ->and($facture->lignes->pluck('formule_id')->all())->toBe([$bureau->id, null]);

    $r = app(ChiffreAffaires::class)->repartition(($this->jour)('2027-03-01'), ($this->jour)('2027-03-10'));
    expect(array_column(array_map(fn ($l) => ['c' => $l['cle'], 'm' => $l['montant']->millimes], $r['activites']), 'm', 'c'))
        ->toBe(['bureaux' => 500_000, 'flex' => 150_000, 'domiciliation' => 90_000, 'salles' => 80_000, 'services' => 60_000])
        ->and(array_sum(array_map(fn ($l) => $l['montant']->millimes, $r['formules'])))->toBe(880_000)
        ->and($r['activites'][0]['part'])->toBe(56.8);

    $premiers = app(ChiffreAffaires::class)->premiersClients(($this->jour)('2027-03-01'), ($this->jour)('2027-03-10'), 1);
    expect($premiers['clients'][0]['id'])->toBe($c1->client_id)->and($premiers['clients'][0]['montant']->millimes)->toBe(560_000)
        ->and($premiers['nombre'])->toBe(4)->and($premiers['part'])->toBe(63.6);
});

it('classe les lignes émises avant la mise à jour', function () {
    $f = factureAbonnement(90_000);
    DB::table('facture_lignes')->update(['activite' => null, 'formule_id' => null]);
    $migration = require database_path('migrations/2026_12_28_000100_create_direction.php');
    (fn () => $this->classerLignesExistantes())->call($migration);
    $ligne = DB::table('facture_lignes')->where('facture_id', $f->id)->first();
    expect($ligne->activite)->toBe('flex')->and($ligne->formule_id)->toBe($f->contrat->formule_id);
});

it('décompose le revenu récurrent en nouveaux, hausses, baisses et départs', function () {
    ($this->contrat)(100_000, '2026-06-01', '2027-01-31'); // part en février
    $hausse = ($this->contrat)(200_000, '2026-03-01', '2027-02-28');
    ($this->contrat)(250_000, '2027-03-01', '2028-02-29', ['client_id' => $hausse->client_id, 'precedent_id' => $hausse->id]);
    $hausse->update(['statut' => 'renouvele']);
    ($this->contrat)(80_000, '2027-02-15', '2028-02-14')->services()->create(['designation' => 'Casier', 'quantite' => 1, 'prix_unitaire' => 5_000]);
    ($this->contrat)(999_000, '2027-01-01', '2027-12-31', ['statut' => 'annule']);

    $r = app(RevenuRecurrent::class);
    [$janvier, $fevrier, $mars] = $r->mouvements(today(), 3);
    expect($janvier['revenu'])->toBe(300_000)
        ->and($fevrier)->toMatchArray(['revenu' => 285_000, 'nouveaux' => 85_000, 'nb_nouveaux' => 1, 'departs' => 100_000, 'nb_departs' => 1, 'hausses' => 0])
        ->and($mars)->toMatchArray(['revenu' => 335_000, 'hausses' => 50_000, 'nouveaux' => 0, 'departs' => 0]);
    foreach ([[$janvier, $fevrier], [$fevrier, $mars]] as [$a, $b]) {
        expect($a['revenu'] + $b['nouveaux'] + $b['hausses'] - $b['baisses'] - $b['departs'])->toBe($b['revenu']);
    }
    // Fins de contrat sur 12 mois : un expiré, un renouvelé.
    expect($r->fidelite(today()))->toMatchArray(['termines' => 2, 'renouveles' => 1, 'expires' => 1, 'taux' => 50.0]);
});

it('compte un renouvellement anticipé sans départ ni nouveau client', function () {
    $c = ($this->contrat)(100_000, '2026-03-15', '2027-03-14');
    app(RenouvelerContrat::class)->handle($c);
    $m = app(RevenuRecurrent::class)->mouvements(($this->jour)('2027-03-31'), 1)[0];
    expect($m)->toMatchArray(['revenu' => 100_000, 'clients' => 1, 'nb_nouveaux' => 0, 'nb_departs' => 0]);
});

it('ventile les impayés par ancienneté, y compris à une date passée', function () {
    $f = ($this->vente)('2027-01-01', 100_000); // net 120,000, échéance 16/01 : 53 jours
    ($this->vente)('2027-03-09', 100_000);
    app(EnregistrerReglement::class)->handle($f, ['date' => ($this->jour)('2027-03-05'), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('20')]);

    $i = app(Encours::class)->impayes(today());
    $parTranche = array_combine(array_column($i['tranches'], 'cle'), array_map(fn ($t) => $t['montant']->millimes, $i['tranches']));
    expect($parTranche)->toBe(['non_echu' => 120_000, 'j30' => 0, 'j60' => 100_000, 'j90' => 0, 'plus' => 0])
        ->and($i['total']->millimes)->toBe(220_000)->and($i['retard']->millimes)->toBe(100_000)
        ->and($i['clients'][0])->toMatchArray(['id' => $f->client_id, 'jours' => 53]);

    // Fin février : le règlement du 5 mars et la facture du 9 mars n'existent pas encore.
    expect(app(Encours::class)->impayes(($this->jour)('2027-02-28'))['total']->millimes)->toBe(120_000)
        ->and(app(Encours::class)->delaiPaiement(($this->jour)('2027-03-01'), today()))->toBe(63);
});

it('prévoit les encaissements : pièces émises, abonnements à facturer et effets', function () {
    $contrat = ($this->contrat)(100_000, '2027-01-01', '2027-05-15');
    app(FacturerAbonnements::class)->facturerPeriode($contrat, ($this->jour)('2027-03-01'), ($this->jour)('2027-04-01')); // échéance 25/03, net 239,000
    $f = ($this->vente)('2027-03-09', 100_000);
    app(EnregistrerReglement::class)->handle($f, ['date' => today(), 'mode' => ModeReglement::Traite, 'montant' => Money::parse('120'), 'numero' => '9', 'echeance' => ($this->jour)('2027-04-20')]);

    $p = app(Encours::class)->previsions(today());
    expect(array_column($p['mois'], 'cle'))->toBe(['2027-03', '2027-04', '2027-05', '2027-06'])
        ->and($p['mois'][0]['factures']->millimes)->toBe(239_000)
        ->and($p['mois'][0]['abonnements']->millimes)->toBe(0)
        ->and($p['mois'][1]['effets']->millimes)->toBe(120_000)
        // Mai : 15 jours sur 31, 48,387 HT + 9,194 TVA + 1,000 timbre ; avril déjà facturé.
        ->and($p['mois'][2]['abonnements']->millimes)->toBe(58_581)
        ->and($p['mois'][3]['total']->millimes)->toBe(0);
});

it('enregistre les objectifs, mesure l’écart et projette la fin d’année', function () {
    Livewire::test(DirectionIndex::class)
        ->call('ouvrirObjectifs')->assertSet('annee', 2027)
        ->set('saisie.m1.ca_ht', '1000')->set('saisie.m1.occupation', '80')->call('recopierJanvier')
        ->set('saisie.m2.occupation', '180')->call('enregistrerObjectifs')->assertHasErrors('saisie.m2.occupation')
        ->set('saisie.m2.occupation', '')->call('enregistrerObjectifs')->assertHasNoErrors()->assertSet('showObjectifs', false);
    expect(Objectif::query()->count())->toBe(12)->and(Objectif::query()->where('mois', '2027-02')->sole()->occupation)->toBeNull();

    ($this->contrat)(100_000, '2027-01-01', '2027-12-31');
    ($this->vente)('2027-01-10', 60_000); // deux mois complets d'historique : 30,000 par mois d'autres ventes
    $s = app(RapportDirection::class)->synthese(PeriodeDirection::pour());
    // 60 + 9 mois × (100 + 30) + mars restant (100 + 30) = 1 360
    expect($s['projection']['projection']->millimes)->toBe(1_360_000)
        ->and($s['projection']['objectif']->millimes)->toBe(12_000_000)
        ->and($s['suivi'][0]['ecart']->millimes)->toBe(-940_000)
        ->and($s['annee']['objectif']->millimes)->toBe(3_000_000);

    // Un mois vidé est retiré.
    Livewire::test(DirectionIndex::class)->call('ouvrirObjectifs')
        ->set('saisie.m12', ['ca_ht' => '', 'occupation' => '', 'nouveaux_clients' => ''])->call('enregistrerObjectifs');
    expect(Objectif::query()->count())->toBe(11);
});

it('donne le revenu par bureau et la conversion des prospects', function () {
    [$b1, $b2] = Bureau::factory()->count(2)->create();
    $c = ($this->contrat)(400_000, '2027-01-01', '2027-12-31', ['bureau_id' => $b1->id]);
    Occupation::query()->create(['bureau_id' => $b1->id, 'client_id' => $c->client_id, 'contrat_id' => $c->id, 'du' => '2027-01-01', 'au' => '2027-12-31']);
    foreach (['gagne' => '2027-03-08', 'perdu' => null, 'nouveau' => null] as $etape => $gagne) {
        $p = Prospect::query()->create(['nom' => $etape, 'source' => 'telephone', 'etape' => $etape, 'gagne_le' => $gagne]);
        DB::table('prospects')->where('id', $p->id)->update(['created_at' => '2027-03-02 09:00']);
    }
    $a = app(RapportDirection::class)->activite(PeriodeDirection::pour());
    expect($a['bureaux']['par_bureau']->millimes)->toBe(200_000)->and($a['bureaux']['occupes'])->toBe(1)
        ->and($a['commercial']['periode'])->toMatchArray(['total' => 3, 'gagnes' => 1, 'perdus' => 1, 'taux' => 50])
        ->and(end($a['commercial']['recus']))->toBe(3)->and(end($a['commercial']['gagnes']))->toBe(1);
});

it('affiche tous les onglets, le PDF et l’export Excel, même sans données', function () {
    foreach ([false, true] as $avecDonnees) {
        if ($avecDonnees) {
            factureAbonnement(90_000);
        }
        foreach (array_keys(DirectionIndex::ONGLETS) as $onglet) {
            $this->get(route('direction.index', ['onglet' => $onglet]))->assertOk()->assertSee(__('direction.onglets.'.$onglet));
        }
        expect($this->get(route('direction.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())->toStartWith('%PDF');
    }

    $p = PeriodeDirection::pour();
    $contenu = Excel::raw(new DirectionExport($p, app(RapportDirection::class)->complet($p)), Maatwebsite\Excel\Excel::XLSX);
    $chemin = tempnam(sys_get_temp_dir(), 'dir');
    file_put_contents($chemin, $contenu);
    $classeur = IOFactory::load($chemin);
    unlink($chemin);
    expect($classeur->getSheetNames())->toHaveCount(10)
        ->and($classeur->getSheetByName('CA et objectifs')->getCell('B4')->getValue())->toEqual(90)
        ->and($classeur->getSheetByName('Par activité')->getCell('C2')->getValue())->toEqual(100);
    $this->get(route('direction.excel'))->assertOk();
});

it('réserve la page à la direction', function () {
    foreach ([Role::Accueil, Role::Comptable] as $role) {
        $this->actingAs(userWithRole($role));
        $this->get(route('direction.index'))->assertForbidden();
        $this->get(route('direction.pdf'))->assertForbidden();
        $this->get(route('direction.excel'))->assertForbidden();
    }
    // Consultation accordée à une personne : pas la saisie des objectifs.
    $u = userWithRole(Role::Comptable);
    $u->givePermissionTo('direction.voir');
    $this->actingAs($u);
    $this->get(route('direction.index'))->assertOk();
    Livewire::test(DirectionIndex::class)->call('ouvrirObjectifs')->assertForbidden();
});

it('envoie une seule fois le rapport du mois écoulé', function () {
    Mail::fake();
    Livewire::test(EditCentre::class)->set('parametres.rapport_direction_actif', true)->call('save')
        ->assertHasErrors('parametres.rapport_direction_destinataires')->assertSet('onglet', 'direction')
        ->set('parametres.rapport_direction_destinataires', 'pas-une-adresse')->call('save')
        ->assertHasErrors('parametres.rapport_direction_destinataires')
        ->set('parametres.rapport_direction_destinataires', "Gerant@exemple.tn\nassocie@exemple.tn; gerant@exemple.tn")->call('save')->assertHasNoErrors();
    expect(Centre::current()->parametres['rapport_direction_destinataires'])->toBe(['gerant@exemple.tn', 'associe@exemple.tn']);

    $this->artisan('citywork:rapport-direction')->assertSuccessful(); // le 10 : trop tard
    Mail::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2027-04-01 08:00'));
    $this->artisan('citywork:rapport-direction')->assertSuccessful();
    $this->artisan('citywork:rapport-direction')->assertSuccessful();
    Mail::assertSent(RapportDirectionMail::class, 1);
    Mail::assertSent(RapportDirectionMail::class, fn (RapportDirectionMail $m) => $m->hasTo('gerant@exemple.tn') && $m->hasTo('associe@exemple.tn')
        && $m->periode->cle() === '2027-03' && count($m->attachments()) === 1);
    expect(RapportEnvoi::query()->sole())->statut->toBe('envoye')->mois->toBe('2027-03');

    // À la demande, depuis la page.
    Livewire::test(DirectionIndex::class)->call('decaler', -1)->assertSet('mois', '2027-03')->call('envoyer');
    Mail::assertSent(RapportDirectionMail::class, 2);
});

it('lit la page en un nombre de requêtes indépendant du nombre de clients', function () {
    $compter = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(RapportDirection::class)->complet(PeriodeDirection::pour());
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    factureAbonnement(90_000);
    $un = $compter();
    foreach (range(1, 6) as $i) {
        factureAbonnement(90_000 + $i);
    }
    expect($compter())->toBeLessThanOrEqual($un);
});
