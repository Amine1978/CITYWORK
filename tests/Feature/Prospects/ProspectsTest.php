<?php

use App\Actions\Facturation\ConvertirDevis;
use App\Actions\Facturation\CreerDevis;
use App\Enums\Role;
use App\Livewire\Clients\ClientIndex;
use App\Livewire\Devis\DevisIndex;
use App\Livewire\Devis\DevisShow;
use App\Livewire\Prospects\DemandeVisite;
use App\Livewire\Prospects\ProspectIndex;
use App\Livewire\Prospects\ProspectShow;
use App\Livewire\Prospects\VisitesAgenda;
use App\Mail\NouveauProspectMail;
use App\Mail\VisiteMail;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Devis;
use App\Models\Formule;
use App\Models\Prospect;
use App\Models\ProspectActivite;
use App\Models\Visite;
use App\Services\Prospects;
use App\Services\Prospects\ImportProspects;
use App\Support\Documents;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'Africa/Tunis'));
    Mail::fake();
    Centre::current()->update(['email' => 'contact@citywork.tn', 'adresse' => '12 rue du Lac, Tunis']);
    $this->accueil = userWithRole(Role::Accueil);
    $this->actingAs($this->accueil);
    $this->formule = Formule::factory()->create(['nom' => 'Bureau privé', 'prix' => 950_000]);
    $this->service = app(Prospects::class);
});

function prospect(array $attributs = []): Prospect
{
    return app(Prospects::class)->creer($attributs + ['nom' => 'Ines Bouaziz', 'societe' => 'GreenTech', 'email' => 'ines@greentech.tn', 'telephone' => '+216 50 210 455'], 'linkedin');
}

it('ouvre les pages à l’accueil et les refuse au comptable', function () {
    $p = prospect();
    $this->get(route('prospects.index'))->assertOk()->assertSee('GreenTech');
    $this->get(route('prospects.show', $p))->assertOk()->assertSee('ines@greentech.tn');
    $this->get(route('prospects.visites'))->assertOk();

    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('prospects.index'))->assertForbidden();
    $this->get(route('prospects.show', $p))->assertForbidden();
});

it('crée un prospect depuis le tiroir et refuse un doublon en cours', function () {
    Livewire::test(ProspectIndex::class)->call('create')
        ->set('form.nom', 'Karim Jaziri')->set('form.email', 'K.Jaziri@conseil.tn')->set('form.source', 'telephone')
        ->set('form.formule_id', (string) $this->formule->id)->set('form.budget', '700')
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $p = Prospect::query()->where('nom', 'Karim Jaziri')->firstOrFail();
    expect($p->email)->toBe('k.jaziri@conseil.tn')->and($p->etape)->toBe('nouveau')
        ->and($p->budget->millimes)->toBe(700_000)->and($p->activites()->count())->toBe(1);

    Livewire::test(ProspectIndex::class)->call('create')
        ->set('form.nom', 'Autre')->set('form.email', 'k.jaziri@conseil.tn')->call('save')
        ->assertHasErrors('form.email');
    expect(Prospect::query()->count())->toBe(1);
});

it('déplace une carte entre les colonnes, trace l’étape et range la colonne', function () {
    $a = prospect(['email' => 'a@x.tn', 'telephone' => null]);
    $b = prospect(['email' => 'b@x.tn', 'telephone' => null]);
    $this->service->deplacer($b, 'contacte');

    Livewire::test(ProspectIndex::class)->call('deplacer', $a->id, 'contacte', [$a->id, $b->id]);

    expect($a->fresh()->etape)->toBe('contacte')->and($a->fresh()->position)->toBe(1)->and($b->fresh()->position)->toBe(2)
        ->and($a->activites()->where('type', 'etape')->value('contenu'))->toBe('Étape : Nouveau → Contacté.');

    Livewire::test(ProspectIndex::class)->call('deplacer', $a->id, 'gagne', [])->assertDispatched('toast');
    expect($a->fresh()->etape)->toBe('contacte');
});

it('enregistre une demande du formulaire public avec une tâche et une alerte au centre', function () {
    RateLimiter::clear('demande-visite:127.0.0.1');
    $c = Livewire::test(DemandeVisite::class);
    $this->travel(5)->seconds();
    $c->set('nom', 'Meriem Gharbi')->set('email', 'meriem@gmail.com')->set('telephone', '22 450 781')
        ->set('formule_id', (string) $this->formule->id)->set('date_visite', '2027-03-15')->set('creneau', 'matin')
        ->set('demande', 'Je cherche un bureau pour 2 personnes.')->set('consentement', true)
        ->call('envoyer')->assertHasNoErrors()->assertSet('envoye', true);

    $p = Prospect::query()->firstOrFail();
    expect($p->source)->toBe('formulaire')->and($p->consentement)->toBeTrue()
        ->and($p->tachesAFaire()->count())->toBe(1)
        ->and($p->activites()->where('type', 'formulaire')->value('contenu'))->toContain('Visite souhaitée le 15/03/2027 (Matin).');
    Mail::assertQueued(NouveauProspectMail::class, fn ($m) => $m->hasTo('contact@citywork.tn'));

    // Même e-mail : la demande s'ajoute à l'historique, sans doublon.
    $this->service->demandePublique(['nom' => 'Meriem', 'email' => 'MERIEM@gmail.com'], 'Relance');
    expect(Prospect::query()->count())->toBe(1)->and($p->activites()->where('type', 'formulaire')->count())->toBe(2);
});

it('écarte les robots du formulaire public et limite les envois', function () {
    RateLimiter::clear('demande-visite:127.0.0.1');
    $remplir = fn ($c) => $c->set('nom', 'Bot')->set('email', 'bot@spam.tn')->set('telephone', '12345678')->set('consentement', true);

    // Champ piège rempli.
    $c = Livewire::test(DemandeVisite::class);
    $this->travel(5)->seconds();
    $remplir($c)->set('site', 'http://spam')->call('envoyer')->assertSet('envoye', true);
    // Envoi trop rapide.
    $remplir(Livewire::test(DemandeVisite::class))->call('envoyer')->assertSet('envoye', true);
    expect(Prospect::query()->count())->toBe(0);
    Mail::assertNothingQueued();

    // Consentement obligatoire.
    Livewire::test(DemandeVisite::class)->set('nom', 'X')->set('email', 'x@x.tn')->set('telephone', '12345678')
        ->call('envoyer')->assertHasErrors('consentement');

    // Cinq demandes par heure et par adresse IP.
    foreach (range(1, 3) as $i) {
        $remplir(Livewire::test(DemandeVisite::class))->call('envoyer')->assertHasNoErrors();
    }
    $remplir(Livewire::test(DemandeVisite::class))->call('envoyer')->assertHasErrors('nom');
});

it('planifie une visite : confirmation avec invitation, rappel la veille une seule fois, compte rendu', function () {
    $p = prospect();
    $debut = CarbonImmutable::parse('2027-03-12 10:30', 'Africa/Tunis');
    $v = $this->service->planifierVisite($p, $debut, 30, $this->accueil->id, true);

    expect($p->fresh()->etape)->toBe('visite_prevue')->and($v->confirmation_envoyee_le)->not->toBeNull();
    Mail::assertSent(VisiteMail::class, function (VisiteMail $m) {
        $ics = $m->attachments()[0];

        return $m->type === 'confirmation' && $m->hasTo('ines@greentech.tn')
            && str_contains($m->envelope()->subject, '12 mars 2027')
            && $ics->as === 'visite.ics';
    });
    expect($v->ics('Tunis', 'CITYWORK'))->toContain('DTSTART:20270312T093000Z')->toContain('METHOD:REQUEST');

    // Rappel : rien deux jours avant, envoyé la veille, pas renvoyé.
    expect($this->service->rappels())->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2027-03-11 10:00', 'Africa/Tunis'));
    expect($this->service->rappels())->toBe(1)->and($this->service->rappels())->toBe(0);
    Mail::assertSent(VisiteMail::class, fn (VisiteMail $m) => $m->type === 'rappel');

    $this->travelTo(CarbonImmutable::parse('2027-03-12 11:30', 'Africa/Tunis'));
    Livewire::test(ProspectShow::class, ['prospect' => $p->fresh()])
        ->call('cloturer', $v->id)->set('compteRendu', '')->call('enregistrerCloture')->assertHasErrors('compteRendu')
        ->set('compteRendu', 'Intéressée par le bureau 3.')->call('enregistrerCloture')->assertHasNoErrors();

    expect($v->fresh()->statut)->toBe('faite')->and($p->fresh()->etape)->toBe('visite_faite')
        ->and($p->tachesAFaire()->value('contenu'))->toBe('Relancer après la visite (devis, questions)');
});

it('prévient d’un conflit de conseiller et crée une relance si le prospect est absent', function () {
    $autre = prospect(['email' => 'autre@x.tn', 'telephone' => null, 'societe' => 'Autre SA']);
    $this->service->planifierVisite($autre, CarbonImmutable::parse('2027-03-11 10:00', 'Africa/Tunis'), 60, $this->accueil->id, false);
    $p = prospect();

    Livewire::test(ProspectShow::class, ['prospect' => $p])->call('nouvelleVisite')
        ->set('visiteDate', '2027-03-11')->set('visiteHeure', '10:30')->set('visiteConseiller', (string) $this->accueil->id)
        ->set('visiteConfirmer', false)->call('enregistrerVisite')
        ->assertDispatched('toast', type: 'warning');

    $v = Visite::query()->where('prospect_id', $p->id)->firstOrFail();
    $this->service->cloreVisite($v, 'absent', null);
    expect($p->tachesAFaire()->value('contenu'))->toBe('Rappeler pour reprogrammer la visite')
        ->and($p->fresh()->etape)->toBe('visite_prevue');
});

it('crée un devis pour un prospect, sans client ni conversion en facture', function () {
    $p = prospect(['formule_id' => $this->formule->id]);

    Livewire::withQueryParams(['prospect' => $p->id])->actingAs(userWithRole(Role::Admin))->test(DevisIndex::class)
        ->assertSet('form.prospect_id', (string) $p->id)->assertSet('form.formule_id', (string) $this->formule->id)
        ->assertSet('form.prix_unitaire', '950,000')
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $devis = Devis::query()->firstOrFail();
    expect($devis->client_id)->toBeNull()->and($devis->prospect_id)->toBe($p->id)
        ->and($p->fresh()->etape)->toBe('devis_envoye')
        ->and(Documents::devis($devis)['destinataire']['nom'])->toBe('GreenTech (Ines Bouaziz)');

    $admin = userWithRole(Role::Admin);
    expect($admin->can('convert', $devis))->toBeFalse();
    expect(fn () => app(ConvertirDevis::class)->handle($devis))->toThrow(DomainException::class);

    $this->actingAs($admin);
    Livewire::test(DevisShow::class, ['devis' => $devis])->assertOk()->assertSee('GreenTech (Ines Bouaziz)')->assertSee('Devis accepté : créer le client');
    $this->get(route('devis.index'))->assertOk()->assertSee('GreenTech (Ines Bouaziz)');
});

it('convertit le prospect en client prérempli et lui rattache ses devis', function () {
    $admin = userWithRole(Role::Admin);
    $this->actingAs($admin);
    $p = prospect(['formule_id' => $this->formule->id, 'besoin' => 'Bureau calme']);
    $devis = app(CreerDevis::class)->handle(null, $this->formule, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2028-03-31'), 12, Money::parse('950'), 'mois', $p);

    Livewire::withQueryParams(['prospect' => $p->id])->test(ClientIndex::class)
        ->assertSet('showDrawer', true)->assertSet('prospectId', $p->id)
        ->assertSet('form.raison_sociale', 'GreenTech')->assertSet('form.contact', 'Ines Bouaziz')
        ->assertSet('form.email', 'ines@greentech.tn')->assertSet('contrat.formule_id', (string) $this->formule->id)
        ->assertSet('contrat.date_debut', '2027-04-01')
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $client = Client::query()->where('raison_sociale', 'GreenTech')->firstOrFail();
    $p->refresh();
    expect($p->etape)->toBe('gagne')->and($p->client_id)->toBe($client->id)->and($p->source)->toBe('linkedin')
        ->and($devis->fresh()->client_id)->toBe($client->id)
        ->and($admin->can('convert', $devis->fresh()))->toBeTrue();

    expect(fn () => $this->service->convertir($p, $client))->toThrow(DomainException::class);
});

it('marque un prospect perdu avec un motif, puis le rouvre', function () {
    $p = prospect();
    $this->service->tache($p, 'Rappeler', CarbonImmutable::now()->addDay());

    Livewire::test(ProspectShow::class, ['prospect' => $p])
        ->call('perdre')->assertHasErrors('motifPerte')
        ->set('motifPerte', 'prix')->set('commentairePerte', 'Trop cher')->call('perdre')->assertHasNoErrors();
    expect($p->fresh()->etape)->toBe('perdu')->and($p->fresh()->motif_perte)->toBe('prix')->and($p->tachesAFaire()->count())->toBe(0);

    Livewire::test(ProspectShow::class, ['prospect' => $p->fresh()])->call('rouvrir');
    expect($p->fresh()->etape)->toBe('contacte')->and($p->fresh()->motif_perte)->toBeNull();
});

it('importe un fichier CSV : colonnes reconnues, doublons et lignes invalides écartés', function () {
    prospect(['email' => 'deja@connu.tn', 'telephone' => null]);
    $csv = tempnam(sys_get_temp_dir(), 'pr').'.csv';
    file_put_contents($csv, implode("\n", [
        'Nom;Société;E-mail;Téléphone;Formule;Source;Date souhaitée',
        'Sonia Trabelsi;Atelier Design;sonia@atelier.tn;97 665 210;bureau privé;Salon;01/05/2027',
        'Hatem Mansour;;;20 778 900;;Facebook Ads;',
        'Déjà Connu;;deja@connu.tn;;;;',
        'Sans Contact;;;;;;',
        ';;;;;;',
        'Sonia bis;;sonia@atelier.tn;;;;',
    ]));
    $import = app(ImportProspects::class);
    $lignes = $import->lire($csv, 'csv');
    @unlink($csv);

    expect(array_column($lignes, 'etat'))->toBe(['nouveau', 'nouveau', 'doublon', 'invalide', 'doublon'])
        ->and($lignes[0]['formule_id'])->toBe($this->formule->id)->and($lignes[0]['source'])->toBe('salon')
        ->and($lignes[0]['date_souhaitee'])->toBe('2027-05-01')->and($lignes[1]['source'])->toBe('facebook');

    expect($import->importer($lignes, $this->accueil->id))->toBe(2)
        ->and(Prospect::query()->where('societe', 'Atelier Design')->value('source'))->toBe('salon');

    expect(fn () => $import->analyser([['Ville', 'Pays'], ['Tunis', 'TN']]))->toThrow(DomainException::class);
});

it('calcule le taux de conversion par source', function () {
    $client = Client::factory()->create();
    $g = prospect(['email' => 'g@x.tn', 'telephone' => null]);
    $this->service->convertir($g, $client);
    $this->service->perdre(prospect(['email' => 'p1@x.tn', 'telephone' => null]), 'prix', null);
    prospect(['email' => 'c@x.tn', 'telephone' => null]);
    app(Prospects::class)->creer(['nom' => 'Site', 'email' => 's@x.tn'], 'site_web');

    $s = $this->service->statistiques(CarbonImmutable::now()->subMonth());
    $linkedin = collect($s['sources'])->firstWhere('source', 'linkedin');
    expect($s['total'])->toBe(4)->and($s['taux'])->toBe(50)
        ->and($linkedin)->toMatchArray(['total' => 3, 'gagnes' => 1, 'perdus' => 1, 'taux' => 50])
        ->and(collect($s['sources'])->firstWhere('source', 'site_web')['taux'])->toBeNull();

    Livewire::test(ProspectIndex::class)->set('vue', 'stats')->assertSee('Conversion par source')->assertSee('LinkedIn');
});

it('affiche l’agenda de la semaine et coche une tâche', function () {
    $p = prospect();
    $this->service->planifierVisite($p, CarbonImmutable::parse('2027-03-11 15:00', 'Africa/Tunis'), 30, null, false);
    $t = $this->service->tache($p, 'Envoyer la plaquette', CarbonImmutable::now()->subHour());

    Livewire::test(VisitesAgenda::class)->assertSee('15:00')->assertSee('Envoyer la plaquette')
        ->call('basculerTache', $t->id);
    expect($t->fresh()->faite_le)->not->toBeNull();

    Livewire::test(VisitesAgenda::class)->call('decaler', 1)->assertDontSee('15:00');
});

it('supprime une fiche sans devis ni client', function () {
    $p = prospect();
    Livewire::test(ProspectShow::class, ['prospect' => $p])->call('supprimer')->assertRedirect(route('prospects.index'));
    expect(Prospect::query()->count())->toBe(0)->and(ProspectActivite::query()->count())->toBe(0);
});
