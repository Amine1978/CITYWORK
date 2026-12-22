<?php

use App\Enums\Role;
use App\Livewire\Centre\EditCentre;
use App\Mail\TestMail;
use App\Services\Messagerie;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

it('décrit la configuration SMTP et reconnaît le mode test', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1025, 'mail.mailers.smtp.username' => null]);
    expect(app(Messagerie::class)->configuration())->toMatchArray(['hote' => '127.0.0.1', 'mode_test' => true, 'identifiant' => false]);

    config(['mail.mailers.smtp.host' => 'mail.citywork.tn', 'mail.mailers.smtp.port' => 465, 'mail.mailers.smtp.username' => 'contact@citywork.tn']);
    expect(app(Messagerie::class)->configuration())->toMatchArray(['hote' => 'mail.citywork.tn', 'chiffrement' => 'SSL/TLS', 'mode_test' => false, 'identifiant' => true]);

    config(['mail.mailers.smtp.port' => 587]);
    expect(app(Messagerie::class)->configuration()['chiffrement'])->toBe('STARTTLS');
});

it('envoie un e-mail de test depuis la fiche du centre et le trace', function () {
    Mail::fake();
    $admin = userWithRole(Role::Admin, ['email' => 'gerant@citywork.tn']);
    $this->actingAs($admin);

    Livewire::test(EditCentre::class)
        ->assertSee('Envoi des e-mails')
        ->assertSet('testDestinataire', 'gerant@citywork.tn')
        ->set('testDestinataire', 'pas-une-adresse')
        ->call('envoyerTest')
        ->assertHasErrors('testDestinataire')
        ->set('testDestinataire', 'test@citywork.tn')
        ->call('envoyerTest')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success');

    Mail::assertSent(TestMail::class, fn (TestMail $m) => $m->hasTo('test@citywork.tn') && $m->demandeur === $admin->name);
    Mail::assertNothingQueued();
    expect(Activity::query()->where('description', 'E-mail de test envoyé')->exists())->toBeTrue();
});

it('affiche l’erreur du serveur sans planter', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
    $this->actingAs(userWithRole(Role::Admin));

    Livewire::test(EditCentre::class)
        ->set('testDestinataire', 'test@citywork.tn')
        ->call('envoyerTest')
        ->assertDispatched('toast', type: 'error');
});

it('limite les envois de test à cinq par minute', function () {
    Mail::fake();
    $this->actingAs(userWithRole(Role::Admin));
    $page = Livewire::test(EditCentre::class)->set('testDestinataire', 'test@citywork.tn');
    foreach (range(1, 6) as $i) {
        $page->call('envoyerTest');
    }

    Mail::assertSentCount(5);
    $page->assertDispatched('toast', type: 'warning');
});

it('vérifie la messagerie en ligne de commande', function () {
    Mail::fake();

    $this->artisan('citywork:mail-test', ['destinataire' => 'ops@citywork.tn'])
        ->expectsOutputToContain('E-mail de test envoyé à ops@citywork.tn.')
        ->assertSuccessful();
    Mail::assertSent(TestMail::class, fn (TestMail $m) => $m->hasTo('ops@citywork.tn'));

    $this->artisan('citywork:mail-test', ['destinataire' => 'invalide'])->assertFailed();
});

it('rend l’e-mail de test avec la configuration', function () {
    $html = (new TestMail(['hote' => 'mail.citywork.tn', 'port' => 465, 'chiffrement' => 'SSL/TLS', 'expediteur' => 'contact@citywork.tn'], 'Gérant'))->render();

    expect($html)->toContain('La messagerie fonctionne')->toContain('mail.citywork.tn')->toContain('Gérant');
});

it('réserve le test au personnel autorisé', function () {
    $this->actingAs(userWithRole(Role::Comptable));
    $this->get(route('centre.edit'))->assertForbidden();
});
