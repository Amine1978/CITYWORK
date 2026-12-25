<?php

use App\Actions\Facturation\EmettreAvoir;
use App\Actions\Facturation\EmettreFacture;
use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Actions\Facturation\SupprimerPiece;
use App\Enums\ModeReglement;
use App\Enums\Role;
use App\Enums\StatutElFatoora;
use App\Enums\StatutFacture;
use App\Enums\TypeFacture;
use App\Livewire\Factures\FactureShow;
use App\Models\Avoir;
use App\Models\Client;
use App\Models\Facture;
use App\Models\FactureElectronique;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->actingAs(userWithRole(Role::Admin));
});

function dernierNumero(string $type): int
{
    return (int) DB::table('document_sequences')->where('type', $type)->where('annee', 2027)->value('dernier_numero');
}

it('supprime la dernière facture, rend son numéro et libère le mois', function () {
    $premiere = factureAbonnement();
    $derniere = factureAbonnement();
    expect($derniere->numero)->toBe('FA-2027-0002');

    $action = app(SupprimerPiece::class);
    expect($action->refusFacture($premiere))->toContain('n’est pas la dernière pièce');
    expect(fn () => $action->supprimerFacture($premiere))->toThrow(DomainException::class);

    expect($action->refusFacture($derniere))->toBeNull();
    $action->supprimerFacture($derniere);

    expect(Facture::query()->whereKey($derniere->id)->exists())->toBeFalse()
        ->and(DB::table('facture_lignes')->where('facture_id', $derniere->id)->exists())->toBeFalse()
        ->and(dernierNumero('facture'))->toBe(1)
        ->and(Activity::query()->where('log_name', 'factures')->where('event', 'deleted')->value('properties')['numero'] ?? null)->toBe('FA-2027-0002');

    // Le mois redevient facturable et la prochaine pièce reprend le numéro.
    $refaite = app(FacturerAbonnements::class)->facturer($derniere->contrat, CarbonImmutable::today());
    expect($refaite->numero)->toBe('FA-2027-0002');
});

it('refuse la suppression d’une pièce réglée ou transmise à El Fatoora', function () {
    $f = factureAbonnement();
    app(EnregistrerReglement::class)->handle($f, ['date' => CarbonImmutable::today(), 'mode' => ModeReglement::Especes, 'montant' => Money::parse('10')]);
    expect(app(SupprimerPiece::class)->refusFacture($f->fresh()))->toContain('a des règlements');

    $g = factureAbonnement();
    FactureElectronique::query()->create(['facture_id' => $g->id, 'numero' => $g->numero, 'statut' => StatutElFatoora::Validee, 'mode' => 'simulation']);
    expect(app(SupprimerPiece::class)->refusFacture($g))->toContain('El Fatoora');

    FactureElectronique::query()->where('facture_id', $g->id)->update(['statut' => StatutElFatoora::ASigner->value]);
    expect(app(SupprimerPiece::class)->refusFacture($g))->toBeNull();
    app(SupprimerPiece::class)->supprimerFacture($g);
    expect(FactureElectronique::query()->where('facture_id', $g->id)->exists())->toBeFalse();
});

it('supprime le dernier avoir : la facture redevient à payer, puis peut être supprimée', function () {
    $f = factureAbonnement();
    $avoir = app(EmettreAvoir::class)->handle($f, 'Erreur');
    $action = app(SupprimerPiece::class);

    expect($action->refusFacture($f->fresh()))->toContain('supprimez d’abord l’avoir');

    $action->supprimerAvoir($avoir);
    $f = $f->fresh();
    expect(Avoir::query()->count())->toBe(0)
        ->and(dernierNumero('avoir'))->toBe(0)
        ->and($f->statut)->toBe(StatutFacture::APayer)
        ->and($f->mois_actif)->toBe($f->mois)
        ->and($f->moisCouverts()->pluck('mois_actif')->all())->toBe([$f->mois]);

    $action->supprimerFacture($f);
    expect(dernierNumero('facture'))->toBe(0);
});

it('refuse de supprimer un avoir si le mois a été refacturé ou si l’avoir n’est pas le dernier', function () {
    $f = factureAbonnement();
    $avoir = app(EmettreAvoir::class)->handle($f, 'Erreur');
    $refaite = app(FacturerAbonnements::class)->facturer($f->contrat, CarbonImmutable::today());

    expect(app(SupprimerPiece::class)->refusAvoir($avoir))->toContain('facturé de nouveau sur '.$refaite->numero);

    $autre = factureAbonnement();
    app(EmettreAvoir::class)->handle($autre, 'Erreur');
    expect(app(SupprimerPiece::class)->refusAvoir($avoir))->toContain('n’est pas la dernière pièce');
});

it('supprime le dernier mémoire de règlement et rend son numéro', function () {
    $client = Client::factory()->create();
    $memoire = app(EmettreFacture::class)->handle($client, TypeFacture::Services,
        [['designation' => 'Photocopies', 'quantite' => 10, 'prix_unitaire' => Money::parse('0,200')]], [], true);
    expect($memoire->numero)->toBe('MR-2027-0001');

    app(SupprimerPiece::class)->supprimerFacture($memoire);
    expect(dernierNumero('memoire'))->toBe(0);
});

it('demande le mot de passe et le mot « erreur », et réserve la suppression à l’administrateur', function () {
    $f = factureAbonnement();

    $this->actingAs(userWithRole(Role::Comptable));
    Livewire::test(FactureShow::class, ['facture' => $f])->call('confirmSupprimer')->assertForbidden();

    $this->actingAs(userWithRole(Role::Admin));
    Livewire::test(FactureShow::class, ['facture' => $f])
        ->assertSee('Supprimer (erreur)')
        ->call('confirmSupprimer')
        ->assertSee('Tapez « erreur » pour confirmer')
        ->set('suppressionMotDePasse', 'mauvais')
        ->set('suppressionConfirmation', 'oui')
        ->call('supprimer')
        ->assertHasErrors(['suppressionMotDePasse', 'suppressionConfirmation' => 'in'])
        ->set('suppressionMotDePasse', 'password')
        ->set('suppressionConfirmation', ' Erreur ')
        ->call('supprimer')
        ->assertHasNoErrors()
        ->assertRedirect(route('factures.index'));

    expect(Facture::query()->whereKey($f->id)->exists())->toBeFalse();
});

it('affiche la raison du refus dans la fenêtre de suppression', function () {
    $f = factureAbonnement();
    factureAbonnement();

    Livewire::test(FactureShow::class, ['facture' => $f])
        ->call('confirmSupprimer')
        ->assertSee('Suppression impossible')
        ->assertSee('laisserait un trou dans la numérotation')
        ->assertDontSee('Tapez « erreur » pour confirmer');
});
