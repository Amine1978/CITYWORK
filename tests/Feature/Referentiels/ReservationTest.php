<?php

use App\Enums\Role;
use App\Exceptions\BureauIndisponible;
use App\Livewire\Bureaux\BureauIndex;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Occupation;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 10)->setTime(9, 0));
    $this->bureau = Bureau::factory()->create(['intitule' => 'Bureau 2']);
    $this->nova = Client::factory()->create(['raison_sociale' => 'Nova Digital']);
    $this->atlas = Client::factory()->create(['raison_sociale' => 'Atlas Conseil']);
    $this->svc = app(Reservations::class);
    $this->svc->reserver($this->bureau, $this->nova, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-06-30'));
});

it('refuse tout chevauchement avec un message précis', function (string $du, string $au) {
    expect(fn () => $this->svc->reserver($this->bureau, $this->atlas, CarbonImmutable::parse($du), CarbonImmutable::parse($au)))
        ->toThrow(BureauIndisponible::class, 'Le bureau Bureau 2 est déjà réservé par Nova Digital du 01/04/2027 au 30/06/2027.');
})->with([
    'à cheval sur le début' => ['2027-03-15', '2027-04-01'],
    'à cheval sur la fin' => ['2027-06-30', '2027-07-15'],
    'à l’intérieur' => ['2027-05-01', '2027-05-02'],
    'englobante' => ['2027-01-01', '2027-12-31'],
]);

it('accepte une réservation qui commence le lendemain de la fin d’une autre (et la veille du début)', function () {
    $apres = $this->svc->reserver($this->bureau, $this->atlas, CarbonImmutable::parse('2027-07-01'), CarbonImmutable::parse('2027-07-31'));
    $avant = $this->svc->reserver($this->bureau, $this->atlas, CarbonImmutable::parse('2027-03-20'), CarbonImmutable::parse('2027-03-31'));

    expect($apres->exists)->toBeTrue()->and($avant->exists)->toBeTrue()
        ->and(Occupation::query()->count())->toBe(3);
});

it('autorise la même période sur un autre bureau', function () {
    $autre = Bureau::factory()->create();

    expect($this->svc->reserver($autre, $this->atlas, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-06-30'))->exists)->toBeTrue();
});

it('liste les bureaux libres sur une période', function () {
    $libre = Bureau::factory()->create(['intitule' => 'Bureau 9']);

    expect($this->svc->libres(CarbonImmutable::parse('2027-05-01'), CarbonImmutable::parse('2027-05-31'))->pluck('id')->all())->toBe([$libre->id])
        ->and($this->svc->libres(CarbonImmutable::parse('2027-07-01'), CarbonImmutable::parse('2027-07-31')))->toHaveCount(2);
});

it('libère un bureau : fin la veille si la réservation a commencé, suppression sinon', function () {
    $enCours = $this->svc->reserver(Bureau::factory()->create(), $this->atlas, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-12-31'));
    $future = Occupation::query()->where('bureau_id', $this->bureau->id)->sole();

    expect($this->svc->liberer($enCours)?->au->toDateString())->toBe('2027-03-09')
        ->and($this->svc->liberer($future))->toBeNull()
        ->and(Occupation::query()->whereKey($future->id)->exists())->toBeFalse();
});

it('réserve depuis la page Bureaux (accueil) et affiche l’erreur de chevauchement', function () {
    $this->actingAs(userWithRole(Role::Accueil));

    Livewire::test(BureauIndex::class)
        ->call('nouvelleReservation', $this->bureau->id)
        ->set('resa.client_id', (string) $this->atlas->id)
        ->set('resa.du', '2027-06-15')
        ->set('resa.au', '2027-07-15')
        ->call('reserver')
        ->assertHasErrors(['resa.bureau_id'])
        ->set('resa.du', '2027-07-01')
        ->call('reserver')
        ->assertHasNoErrors()
        ->assertSet('showResaDrawer', false);

    expect(Occupation::query()->where('client_id', $this->atlas->id)->count())->toBe(1);
});

it('refuse une période dont la fin précède le début', function () {
    $this->actingAs(userWithRole(Role::Admin));

    Livewire::test(BureauIndex::class)
        ->call('nouvelleReservation', $this->bureau->id)
        ->set('resa.client_id', (string) $this->atlas->id)
        ->set('resa.du', '2027-08-10')
        ->set('resa.au', '2027-08-01')
        ->call('reserver')
        ->assertHasErrors(['resa.au' => 'after_or_equal']);
});

it('calcule l’occupation à la date de situation', function () {
    $this->actingAs(userWithRole(Role::Admin));
    Bureau::factory()->create();

    Livewire::test(BureauIndex::class)
        ->assertSet('stats', fn ($s) => $s['occupes'] === 0 && $s['taux'] === 0)
        ->set('date', '2027-05-01')
        ->assertSet('stats', fn ($s) => $s['occupes'] === 1 && $s['vides'] === 1 && $s['taux'] === 50)
        ->assertSee('Nova Digital')
        ->set('vue', 'frise')->set('mois', '2027-05')->assertSee('Nova Digital')
        ->set('vue', 'reservations')->set('filtre', 'a_venir')->assertSee('Nova Digital');
});

it('ajoute, renomme et ne supprime un bureau que sans réservation', function () {
    $this->actingAs(userWithRole(Role::Admin));
    $vide = Bureau::factory()->create(['intitule' => 'Bureau 5']);

    Livewire::test(BureauIndex::class)
        ->call('gererBureaux')
        ->set('nouveauBureau', 'Bureau 2')->call('ajouterBureau')->assertHasErrors(['nouveauBureau' => 'unique'])
        ->set('nouveauBureau', 'Open space A')->call('ajouterBureau')->assertHasNoErrors()
        ->set("intitules.{$vide->id}", 'Bureau 5 bis')->call('renommerBureau', $vide->id)->assertHasNoErrors()
        ->call('supprimerBureau', $this->bureau->id)
        ->call('supprimerBureau', $vide->id);

    expect(Bureau::query()->pluck('intitule')->sort()->values()->all())->toBe(['Bureau 2', 'Open space A']);
});

it('interdit au comptable de réserver', function () {
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(BureauIndex::class)->assertOk()->call('nouvelleReservation')->assertForbidden();
});
