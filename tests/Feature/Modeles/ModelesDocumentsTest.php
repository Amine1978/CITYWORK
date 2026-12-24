<?php

use App\Enums\Role;
use App\Enums\TypeActe;
use App\Livewire\Parametres\ModelesDocuments;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\Formule;
use App\Models\ModeleActe;
use App\Services\ModelesActes;
use App\Services\SignaturesContrats;
use App\Support\Actes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    $this->actingAs($this->admin = userWithRole(Role::Admin));
    $this->service = app(ModelesActes::class);
    $this->client = Client::factory()->create(['raison_sociale' => 'Atlas Conseil', 'email' => 'sami@atlas.tn']);
    $this->contrat = Contrat::factory()->create([
        'client_id' => $this->client->id,
        'formule_id' => Formule::factory()->create(['nom' => 'Domiciliation', 'reserve_bureau' => false, 'majoration' => 0])->id,
    ]);
    dossierComplet($this->client->id);
});

/** Contenu du modèle de domiciliation avec l'article 7 remplacé. */
function domiciliationAvecPreavis(string $texte): array
{
    $contenu = ModelesActes::origine(TypeActe::ContratDomiciliation);
    $contenu['articles'][6]['texte'] = $texte;

    return $contenu;
}

it('applique le texte d’origine, puis chaque nouvelle version, et restaure une version', function () {
    expect($this->service->enVigueur(TypeActe::ContratDomiciliation)['version'])->toBe(0)
        ->and(Actes::contrat($this->contrat)['articles'][6]['html'])->toContain('préavis de 1 mois');

    $v1 = $this->service->enregistrer(TypeActe::ContratDomiciliation, domiciliationAvecPreavis('Préavis de **deux** mois pour {client}.'), 'Préavis porté à 2 mois', $this->admin);
    $acte = Actes::contrat($this->contrat);
    expect($v1->version)->toBe(1)
        ->and($acte['modele'])->toBe(['type' => 'contrat_domiciliation', 'version' => 1])
        ->and($acte['articles'][6]['html'])->toBe('<p>Préavis de <strong>deux</strong> mois pour Atlas Conseil.</p>')
        ->and(Actes::contrat(Contrat::factory()->create(['formule_id' => Formule::factory()->create(['nom' => 'Bureau privé', 'reserve_bureau' => true])->id]))['articles'][6]['html'])
        ->toContain('préavis de 1 mois'); // le modèle de location n'a pas changé

    $this->service->restaurer(ModeleActe::query()->where('version', 1)->sole(), $this->admin);
    $this->service->revenirAOrigine(TypeActe::ContratDomiciliation, $this->admin);
    expect($this->service->versions(TypeActe::ContratDomiciliation)->pluck('version')->all())->toBe([3, 2, 1])
        ->and(ModeleActe::query()->where('version', 2)->value('note'))->toBe('Restauration de la version 1')
        ->and(Actes::contrat($this->contrat)['articles'][6]['html'])->toContain('préavis de 1 mois');
});

it('refuse un modèle invalide', function () {
    $contenu = domiciliationAvecPreavis('Préavis {inconnu} [si bureau]');
    expect($this->service->erreurs(TypeActe::ContratDomiciliation, $contenu))->toHaveKey('articles.6.texte')
        ->and(fn () => $this->service->enregistrer(TypeActe::ContratDomiciliation, $contenu))->toThrow(InvalidArgumentException::class)
        ->and($this->service->erreurs(TypeActe::Attestation, ['titre' => '', 'texte' => 'ok']))->toHaveKey('titre')
        ->and($this->service->erreurs(TypeActe::ContratLocation, ['titre' => 'X', 'articles' => []]))->toHaveKey('articles');
});

it('garde le texte de l’époque pour un contrat envoyé pour signature', function () {
    Mail::fake();
    Storage::fake('local');
    [$signature] = app(SignaturesContrats::class)->envoyer($this->contrat);
    $this->service->enregistrer(TypeActe::ContratDomiciliation, domiciliationAvecPreavis('Nouveau préavis de trois mois.'), null, $this->admin);

    $instantane = $signature->fresh()->acte;
    expect($instantane['modele']['version'])->toBe(0)
        ->and($instantane['articles'][6]['html'])->toContain('préavis de 1 mois')
        ->and(view('documents.actes.contrat', ['acte' => $instantane])->render())->not->toContain('trois mois')
        ->and(Actes::contrat($this->contrat)['articles'][6]['html'])->toContain('trois mois');
});

it('utilise le modèle dans le PDF et le Word, attestation comprise', function () {
    $this->service->enregistrer(TypeActe::Attestation, ['titre' => 'Attestation de siège', 'texte' => "Nous certifions que **{client}** {domiciliee} chez {centre}.\n\n- Formule : {formule}"], null, $this->admin);

    $word = $this->get(route('contrats.download', ['contrat' => $this->contrat, 'type' => 'attestation', 'format' => 'docx']))->assertOk();
    expect(docxTexte(fichierTelecharge($word)))->toContain('Attestation de siège')->toContain('Nous certifions que Atlas Conseil est domiciliée')->toContain('Formule : Domiciliation');
    $this->get(route('contrats.document', ['contrat' => $this->contrat, 'type' => 'attestation']))->assertOk()->assertSee('Attestation de siège');
    $this->get(route('contrats.download', ['contrat' => $this->contrat, 'type' => 'attestation', 'format' => 'pdf']))->assertOk();
});

it('modifie, prévisualise, enregistre, compare et restaure depuis l’écran', function () {
    $page = Livewire::test(ModelesDocuments::class)
        ->assertSee('Contrat de domiciliation d’entreprise')
        ->set('contenu.articles.6.texte', 'Préavis de deux mois, {client}.')
        ->assertSee('Préavis de deux mois, Atlas Conseil.')
        ->assertSee('Modifications non enregistrées')
        ->set('contenu.articles.0.texte', 'Texte {faux}')->assertSee('Champ inconnu : {faux}.')
        ->call('enregistrer')->assertDispatched('toast');
    expect(ModeleActe::query()->count())->toBe(0);

    $page->set('contenu.articles.0.texte', 'Objet : domiciliation de {client}.')
        ->call('ajouterArticle')->call('deplacerArticle', 8, -1)
        ->set('note', 'Révision 2027')->call('enregistrer');
    $v1 = ModeleActe::query()->sole();
    expect($v1->version)->toBe(1)->and($v1->note)->toBe('Révision 2027')->and($v1->auteur_id)->toBe($this->admin->id)
        ->and(array_column($v1->contenu['articles'], 'titre'))->toHaveCount(9)
        ->and($v1->contenu['articles'][7]['titre'])->toBe('Nouvel article');

    $page->set('contenu.articles.6.texte', 'Préavis de six mois.')->call('enregistrer');
    $page->call('comparer', $v1->id)->assertSet('showCompare', true)
        ->assertSeeHtml('Préavis de <del>deux mois, {client}.</del><ins>six mois.</ins>');
    $page->call('restaurer', $v1->id);
    expect(app(ModelesActes::class)->enVigueur(TypeActe::ContratDomiciliation))->toMatchArray(['version' => 3])
        ->and(Actes::contrat($this->contrat)['articles'][6]['html'])->toContain('deux mois');

    Livewire::test(ModelesDocuments::class)->set('type', 'attestation')->assertSee('Texte de l’attestation')->assertSee('est domiciliée');
});

it('réserve les modèles aux administrateurs', function () {
    foreach ([Role::Comptable, Role::Accueil] as $role) {
        $this->actingAs(userWithRole($role));
        $this->get(route('modeles.edit'))->assertForbidden();
    }
    $this->actingAs($this->admin)->get(route('modeles.edit'))->assertOk()->assertSee('Modèles de documents');
});
