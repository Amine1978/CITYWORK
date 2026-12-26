<?php

use App\Actions\Contrats\RenouvelerContrat;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Role;
use App\Enums\StatutContrat;
use App\Enums\TypeActe;
use App\Livewire\Contrats\ContratAvenants;
use App\Livewire\Parametres\ModelesDocuments;
use App\Mail\CodeSignatureMail;
use App\Models\Avenant;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\DepotGarantie;
use App\Models\Formule;
use App\Models\Occupation;
use App\Models\SignatureContrat;
use App\Services\Avenants;
use App\Services\Reservations;
use App\Services\SignaturesContrats;
use App\Support\Actes;
use App\Support\ImageSignature;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    $this->actingAs(userWithRole(Role::Admin));
    $this->formule = Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 900_000, 'majoration' => 0, 'caution_mois' => 1, 'reserve_bureau' => true]);
    $this->b12 = Bureau::factory()->create(['intitule' => 'B-12']);
    $this->b14 = Bureau::factory()->create(['intitule' => 'B-14']);
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'email' => 'sami@atlas.tn', 'contact' => 'Sami Ben Ali']);
    $this->contrat = Contrat::factory()->create([
        'client_id' => $this->client->id, 'formule_id' => $this->formule->id, 'bureau_id' => $this->b12->id,
        'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31', 'prix_mensuel' => Money::ofMillimes(800_000),
    ]);
    app(Reservations::class)->reserver($this->b12, $this->client, $this->contrat->date_debut, $this->contrat->date_fin, $this->contrat);
    $this->avenants = app(Avenants::class);
});

/** Code de signature capturé (dernier e-mail de code). */
function codeAvenant(): string
{
    $code = '';
    Mail::assertSent(CodeSignatureMail::class, function (CodeSignatureMail $m) use (&$code) {
        $code = $m->code;

        return true;
    });

    return $code;
}

function signatureAvenantPng(): string
{
    $img = imagecreatetruecolor(600, 200);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));
    imagesetthickness($img, 6);
    imageline($img, 40, 150, 560, 40, (int) imagecolorallocate($img, 20, 30, 70));
    ob_start();
    imagepng($img);

    return ImageSignature::dataUri((string) ob_get_clean());
}

it('ouvre une nouvelle période à la date d’effet et facture le mois au prorata', function () {
    $avenant = $this->avenants->creer($this->contrat, [
        'date_effet' => '2027-04-16', 'change_prix' => true, 'prix_mensuel' => Money::ofMillimes(1_000_000),
    ]);
    expect($avenant->numero)->toBe(1)->and($avenant->statut)->toBe(Avenant::BROUILLON)
        ->and($avenant->avant['prix'])->toBe(800_000)
        ->and($avenant->resume())->toBe(['Redevance : '.Money::ofMillimes(800_000)->format().' → '.Money::ofMillimes(1_000_000)->format().' HT']);

    $this->avenants->appliquer($avenant, auth()->user(), true);

    $ancien = $this->contrat->fresh();
    $nouveau = Contrat::query()->where('issu_avenant_id', $avenant->id)->firstOrFail();
    expect($ancien->statut)->toBe(StatutContrat::Modifie)
        ->and($ancien->date_fin->toDateString())->toBe('2027-04-15')
        ->and($ancien->etatLabel())->toBe('Modifié par avenant (jusqu’au 15/04/2027)')
        ->and($nouveau->date_debut->toDateString())->toBe('2027-04-16')
        ->and($nouveau->date_fin->toDateString())->toBe('2027-12-31')
        ->and($nouveau->prix_mensuel->millimes)->toBe(1_000_000)
        ->and($nouveau->precedent_id)->toBe($ancien->id)
        ->and($nouveau->bureau_id)->toBe($this->b12->id)
        ->and($avenant->fresh()->statut)->toBe(Avenant::APPLIQUE)
        ->and($avenant->fresh()->valide_manuellement)->toBeTrue()
        ->and($avenant->fresh()->contrat_resultant_id)->toBe($nouveau->id);

    // Réservation : l'ancienne s'arrête la veille, la nouvelle couvre la suite, sans chevauchement.
    expect(Occupation::query()->where('contrat_id', $ancien->id)->value('au')->toDateString())->toBe('2027-04-15')
        ->and(Occupation::query()->where('contrat_id', $nouveau->id)->value('du')->toDateString())->toBe('2027-04-16');

    // Le dépôt de garantie suit le contrat ; il reste en cours.
    expect(DepotGarantie::query()->where('client_id', $this->client->id)->count())->toBe(1)
        ->and(DepotGarantie::query()->value('contrat_id'))->toBe($nouveau->id)
        ->and(Contrat::query()->enCours()->where('client_id', $this->client->id)->count())->toBe(2);

    // Avril : 15 jours à 800 et 15 jours à 1 000.
    $lignes = FacturerAbonnements::lignesDuMois($nouveau, '2027-04');
    expect($lignes)->toHaveCount(2)
        ->and($lignes[0]['prix_unitaire']->millimes)->toBe(400_000)
        ->and($lignes[1]['prix_unitaire']->millimes)->toBe(500_000)
        ->and(FacturerAbonnements::lignesDuMois($nouveau, '2027-05')[0]['prix_unitaire']->millimes)->toBe(1_000_000);

    // Une seule pièce par client et par mois.
    $facture = app(FacturerAbonnements::class)->handle(CarbonImmutable::parse('2027-04-01'))['creees']->sole();
    expect($facture->total_ht->millimes)->toBe(900_000);
});

it('change de bureau, ajoute des services mensuels et les reprend au renouvellement', function () {
    $avenant = $this->avenants->creer($this->contrat, [
        'date_effet' => '2027-05-01', 'change_bureau' => true, 'bureau_id' => $this->b14->id,
        'services' => [['service_id' => null, 'designation' => 'Place de parking', 'unite' => 'mois', 'quantite' => 2, 'prix_unitaire' => 50_000]],
        'clause' => 'Accès au parking de 7 h à 21 h.',
    ]);
    $this->avenants->appliquer($avenant);
    $nouveau = Contrat::query()->where('issu_avenant_id', $avenant->id)->firstOrFail();

    expect($nouveau->bureau_id)->toBe($this->b14->id)
        ->and($nouveau->prix_mensuel->millimes)->toBe(800_000)
        ->and($nouveau->services)->toHaveCount(1)
        ->and($nouveau->totalServices()->millimes)->toBe(100_000)
        ->and(Occupation::query()->where('bureau_id', $this->b12->id)->value('au')->toDateString())->toBe('2027-04-30')
        ->and(app(Reservations::class)->conflit($this->b12->id, CarbonImmutable::parse('2027-05-01'), CarbonImmutable::parse('2027-12-31')))->toBeNull();

    $lignes = FacturerAbonnements::lignesDuMois($nouveau, '2027-05');
    expect($lignes)->toHaveCount(2)
        ->and($lignes[1]['designation'])->toBe('Place de parking – 2027-05 – Période : du 01/05/2027 au 31/05/2027')
        ->and($lignes[1]['quantite'])->toBe(2);
    $facture = app(FacturerAbonnements::class)->facturer($nouveau, CarbonImmutable::parse('2027-05-01'));
    expect($facture->total_ht->millimes)->toBe(900_000);

    $renouvele = app(RenouvelerContrat::class)->handle($nouveau)->contrat;
    expect($renouvele->services()->count())->toBe(1)
        ->and($renouvele->services()->value('designation'))->toBe('Place de parking');
});

it('modifie sur place la date de fin et refuse un bureau déjà réservé', function () {
    $avenant = $this->avenants->creer($this->contrat, ['date_effet' => '2027-03-10', 'date_fin' => '2028-06-30']);
    expect($avenant->changeConditions())->toBeFalse();
    $this->avenants->appliquer($avenant);

    expect(Contrat::query()->count())->toBe(1)
        ->and($this->contrat->fresh()->date_fin->toDateString())->toBe('2028-06-30')
        ->and($this->contrat->fresh()->statut)->toBe(StatutContrat::Actif)
        ->and(Occupation::query()->where('contrat_id', $this->contrat->id)->value('au')->toDateString())->toBe('2028-06-30');

    // Bureau B-14 réservé par un autre client : avertissement, puis refus à l'application.
    $autre = Client::factory()->create(['raison_sociale' => 'Nova Tech']);
    app(Reservations::class)->reserver($this->b14, $autre, CarbonImmutable::parse('2027-06-01'), CarbonImmutable::parse('2027-08-31'));
    $deuxieme = $this->avenants->creer($this->contrat->fresh(), ['date_effet' => '2027-04-01', 'change_bureau' => true, 'bureau_id' => $this->b14->id]);
    expect($deuxieme->numero)->toBe(2)
        ->and(implode(' ', $this->avenants->avertissements($deuxieme)))->toContain('Nova Tech')
        ->and(fn () => $this->avenants->appliquer($deuxieme))->toThrow(DomainException::class, 'Bureau indisponible');
    expect($deuxieme->fresh()->statut)->toBe(Avenant::BROUILLON)
        ->and(Contrat::query()->count())->toBe(1);
});

it('numérote les avenants sur toute la chaîne et refuse les avenants vides ou concurrents', function () {
    $premier = $this->avenants->creer($this->contrat, ['date_effet' => '2027-04-01', 'change_prix' => true, 'prix_mensuel' => Money::ofMillimes(850_000)]);
    expect(fn () => $this->avenants->creer($this->contrat, ['date_effet' => '2027-04-01', 'clause' => 'X']))
        ->toThrow(DomainException::class, 'déjà en cours');
    $this->avenants->appliquer($premier);
    $periode = Contrat::query()->where('issu_avenant_id', $premier->id)->firstOrFail();

    expect(fn () => $this->avenants->creer($this->contrat->fresh(), ['date_effet' => '2027-04-01', 'clause' => 'X']))
        ->toThrow(DomainException::class, 'contrat actif');
    expect(fn () => $this->avenants->creer($periode, ['date_effet' => '2027-05-01']))
        ->toThrow(DomainException::class, 'ne modifie rien');
    expect(fn () => $this->avenants->creer($periode, ['date_effet' => '2028-02-01', 'clause' => 'X']))
        ->toThrow(DomainException::class, 'comprise dans le contrat');

    $second = $this->avenants->creer($periode, ['date_effet' => '2027-06-01', 'formule_id' => Formule::factory()->create(['nom' => 'Coworking', 'reserve_bureau' => false, 'prix' => 300_000])->id]);
    expect($second->numero)->toBe(2)
        ->and($second->contrat_origine_id)->toBe($this->contrat->id)
        ->and($second->change_bureau)->toBeTrue()->and($second->bureau_id)->toBeNull();
    $this->avenants->appliquer($second);
    $derniere = Contrat::query()->where('issu_avenant_id', $second->id)->firstOrFail();
    expect($derniere->prix_mensuel)->toBeNull()
        ->and($derniere->bureau_id)->toBeNull()
        ->and($derniere->origine()->id)->toBe($this->contrat->id)
        ->and($this->contrat->fresh()->finDeChaine()->toDateString())->toBe('2027-12-31');

    // L'attestation couvre toute la chaîne.
    $acte = Actes::attestation($periode->fresh());
    expect($acte['du'])->toBe('01/01/2027')->and($acte['au'])->toBe('31/12/2027');
});

it('signe l’avenant en ligne et l’applique, ou le garde « signé » en cas d’empêchement', function () {
    $avenant = $this->avenants->creer($this->contrat, ['date_effet' => '2027-04-01', 'change_prix' => true, 'prix_mensuel' => Money::ofMillimes(950_000)]);
    $service = app(SignaturesContrats::class);
    [$s] = $service->envoyerAvenant($avenant);

    expect($avenant->fresh()->statut)->toBe(Avenant::ENVOYE)
        ->and($s->avenant_id)->toBe($avenant->id)
        ->and($s->acte['title'])->toBe('Avenant n° 1 au contrat de location d’espace de travail')
        ->and($s->document_html)->toContain(Money::ofMillimes(950_000)->format())->toContain('prise d’effet le 01/04/2027')
        ->and($this->contrat->derniereSignature()->first())->toBeNull();
    expect(fn () => $this->avenants->modifier($avenant->fresh(), ['date_effet' => '2027-05-01', 'clause' => 'X']))
        ->toThrow(DomainException::class, 'ne peut plus être modifié');

    $service->envoyerCode($s, null);
    $service->signer($s->fresh(), ['nom' => 'Sami Ben Ali', 'code' => codeAvenant(), 'image' => signatureAvenantPng(), 'mode' => 'trace']);

    expect($avenant->fresh()->statut)->toBe(Avenant::APPLIQUE)
        ->and($avenant->fresh()->valide_manuellement)->toBeFalse()
        ->and(Contrat::query()->where('issu_avenant_id', $avenant->id)->firstOrFail()->prix_mensuel->millimes)->toBe(950_000);
    $this->get(route('avenants.signature.pdf', $avenant))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($service->nomFichier($s->fresh()))->toBe('Avenant-'.$this->client->compte_comptable.'-2027-01-01-n1-signe');

    // Bureau devenu occupé entre l'envoi et la signature : signé, à appliquer après correction.
    $periode = Contrat::query()->where('issu_avenant_id', $avenant->id)->firstOrFail();
    $deux = $this->avenants->creer($periode, ['date_effet' => '2027-06-01', 'change_bureau' => true, 'bureau_id' => $this->b14->id]);
    [$s2] = $service->envoyerAvenant($deux);
    app(Reservations::class)->reserver($this->b14, Client::factory()->create(), CarbonImmutable::parse('2027-07-01'), CarbonImmutable::parse('2027-07-31'));
    Mail::fake();
    $service->envoyerCode($s2, null);
    $service->signer($s2->fresh(), ['nom' => 'Sami Ben Ali', 'code' => codeAvenant(), 'image' => signatureAvenantPng(), 'mode' => 'trace']);
    expect($deux->fresh()->statut)->toBe(Avenant::SIGNE)
        ->and($deux->fresh()->erreur)->toContain('Bureau indisponible')
        ->and($periode->fresh()->statut)->toBe(StatutContrat::Actif);
});

it('signale les mois déjà facturés à partir de la date d’effet', function () {
    app(FacturerAbonnements::class)->facturer($this->contrat, CarbonImmutable::parse('2027-04-01'));
    $avenant = $this->avenants->creer($this->contrat, ['date_effet' => '2027-04-15', 'change_prix' => true, 'prix_mensuel' => Money::ofMillimes(1_000_000)]);

    expect($this->avenants->avertissements($avenant))->toHaveCount(1)
        ->and($this->avenants->avertissements($avenant)[0])->toContain('2027-04');
});

it('prépare, valide et annule un avenant depuis la fiche client', function () {
    $page = Livewire::test(ContratAvenants::class, ['clientId' => $this->client->id])
        ->call('nouveau')
        ->assertSet('date_effet', '2027-04-01')->assertSet('prix', '800,000')
        ->set('change_prix', true)->set('prix', 'abc')
        ->call('enregistrer')->assertHasErrors('prix')
        ->set('prix', '875,500')->set('clause', 'Révision tarifaire convenue.')
        ->call('ajouterService')->set('services.0.designation', 'Casier')->set('services.0.prix', '15')
        ->call('enregistrer')->assertHasNoErrors()->assertSet('showForm', false);

    $avenant = Avenant::query()->sole();
    expect($avenant->prix_mensuel->millimes)->toBe(875_500)
        ->and($avenant->services[0]['prix_unitaire'])->toBe(15_000)
        ->and($avenant->clause)->toBe('Révision tarifaire convenue.');

    $this->get(route('avenants.document', $avenant))->assertOk()->assertSee('Avenant n° 1')->assertSee(Money::ofMillimes(875_500)->format())->assertSee('Révision tarifaire convenue.');
    $this->get(route('avenants.download', [$avenant, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('avenants.download', [$avenant, 'docx']))->assertOk();

    $page->call('confirmerAppliquer', $avenant->id)->assertSet('showAppliquer', true)
        ->call('appliquer')->assertDispatched('contrat-modifie');
    expect($avenant->fresh()->statut)->toBe(Avenant::APPLIQUE);

    // Brouillon supprimé, avenant envoyé annulé (lien de signature annulé).
    $periode = Contrat::query()->where('issu_avenant_id', $avenant->id)->firstOrFail();
    $brouillon = $this->avenants->creer($periode, ['date_effet' => '2027-06-01', 'clause' => 'Y']);
    $page->call('annuler', $brouillon->id);
    expect(Avenant::query()->find($brouillon->id))->toBeNull();
    $envoye = $this->avenants->creer($periode, ['date_effet' => '2027-06-01', 'clause' => 'Z']);
    [$sig] = app(SignaturesContrats::class)->envoyerAvenant($envoye);
    $page->call('annuler', $envoye->id);
    expect($envoye->fresh()->statut)->toBe(Avenant::ANNULE)->and($sig->fresh()->statut)->toBe(SignatureContrat::ANNULEE);
});

it('réserve la préparation aux gestionnaires de contrats', function () {
    $this->actingAs(userWithRole(Role::Accueil));
    Livewire::test(ContratAvenants::class, ['clientId' => $this->client->id])->call('nouveau')->assertForbidden();

    $this->actingAs(userWithRole(Role::Comptable));
    $avenant = Avenant::query()->forceCreate([
        'contrat_id' => $this->contrat->id, 'contrat_origine_id' => $this->contrat->id, 'numero' => 1, 'date_effet' => '2027-04-01',
        'clause' => 'X', 'avant' => Avenants::conditions($this->contrat),
    ]);
    $this->get(route('avenants.document', $avenant))->assertOk();
    Livewire::test(ContratAvenants::class, ['clientId' => $this->client->id])->call('confirmerAppliquer', $avenant->id)->assertForbidden();
});

it('montre au client ses avenants envoyés ou appliqués, jamais les brouillons ni ceux des autres', function () {
    $brouillon = $this->avenants->creer($this->contrat, ['date_effet' => '2027-04-01', 'clause' => 'Brouillon interne']);
    $autreClient = Client::factory()->create();
    $autreContrat = Contrat::factory()->create(['client_id' => $autreClient->id, 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);
    $autre = $this->avenants->creer($autreContrat, ['date_effet' => '2027-04-01', 'clause' => 'Autre']);
    app(SignaturesContrats::class)->envoyerAvenant($autre);

    $portail = userWithRole(Role::Client, ['client_id' => $this->client->id]);
    $this->actingAs($portail);
    $this->get(route('portal.home'))->assertOk()->assertDontSee('Avenants à votre contrat');
    $this->get(route('portal.avenants.download', [$brouillon, 'pdf']))->assertForbidden();
    $this->get(route('portal.avenants.download', [$autre, 'pdf']))->assertNotFound();

    $this->actingAs(userWithRole(Role::Admin));
    [$sig] = app(SignaturesContrats::class)->envoyerAvenant($brouillon);
    $this->actingAs($portail);
    $this->get(route('portal.home'))->assertOk()->assertSee('Avenants à votre contrat')->assertSee('Avenant n° 1')
        ->assertSee(route('portal.signature', $sig));
    $this->get(route('portal.avenants.download', [$brouillon, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('avenants.document', $brouillon))->assertRedirect();
});

it('propose un modèle d’avenant modifiable avec aperçu', function () {
    Livewire::withQueryParams(['modele' => TypeActe::Avenant->value])->test(ModelesDocuments::class)
        ->assertOk()->assertSee('Avenant n° 1 au contrat de location', false)->assertSee(Money::ofMillimes(880_000)->format(), false);
});
