<?php

namespace App\Console\Commands;

use App\Models\Centre;
use App\Services\Messagerie;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Vérifie l'envoi des e-mails : affiche la configuration et envoie un e-mail de test.
 */
class TesterMessagerie extends Command
{
    protected $signature = 'citywork:mail-test {destinataire? : Adresse de test (par défaut, l’e-mail du centre)}';

    protected $description = 'Affiche la configuration SMTP et envoie un e-mail de test';

    public function handle(Messagerie $messagerie): int
    {
        $c = $messagerie->configuration();
        $this->table([__('messagerie.fields.parametre'), __('messagerie.fields.valeur')], [
            [__('messagerie.fields.mailer'), $c['mailer']],
            [__('messagerie.fields.hote'), $c['hote'] ?? '—'],
            [__('messagerie.fields.port'), ($c['port'] ?? '—').' ('.$c['chiffrement'].')'],
            [__('messagerie.fields.identifiant'), $c['identifiant'] ? __('ui.yes') : __('ui.no')],
            [__('messagerie.fields.expediteur'), $c['nom'].' <'.$c['expediteur'].'>'],
        ]);
        if ($c['mode_test']) {
            $this->warn(__('messagerie.test_mode'));
        }

        $destinataire = (string) ($this->argument('destinataire') ?: Centre::current()->email);
        if (Validator::make(['e' => $destinataire], ['e' => 'required|email'])->fails()) {
            $this->error(__('messagerie.command.no_recipient'));

            return self::FAILURE;
        }

        try {
            $messagerie->envoyerTest($destinataire);
        } catch (\RuntimeException $e) {
            $this->error(__('messagerie.failed', ['erreur' => $e->getMessage()]));

            return self::FAILURE;
        }

        $this->info(__('messagerie.sent', ['email' => $destinataire]));

        return self::SUCCESS;
    }
}
