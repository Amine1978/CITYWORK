<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Mail\DeclarationTejMail;
use App\Models\User;
use App\Services\Tej\DeclarationsTej;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Fichier TEJ du mois écoulé, dès le 1er : préparé une fois tous les certificats complets. Un
 * message part au début du mois, puis un rappel avant l'échéance si rien n'est déposé.
 */
class PreparerTej extends Command
{
    protected $signature = 'citywork:tej';

    protected $description = 'Prépare le fichier TEJ des retenues à la source du mois écoulé et prévient les gestionnaires';

    public function handle(DeclarationsTej $declarations): int
    {
        $aujourdhui = CarbonImmutable::today();
        $mois = $aujourdhui->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        $certificats = $declarations->certificats($mois)->filter(fn ($c) => $c->dansFichier());
        if ($certificats->isEmpty() || DeclarationsTej::deposee($mois) !== null) {
            $this->info(__('tej.command.rien'));

            return self::SUCCESS;
        }

        $raison = null;
        try {
            $declarations->preparer($mois);
            $this->info(__('tej.command.pret', ['mois' => Fmt::mois($mois)]));
        } catch (DomainException $e) {
            $raison = $e->getMessage();
            $this->warn(__('tej.command.incomplet', ['mois' => Fmt::mois($mois), 'raison' => $raison]));
        }

        $rappel = $aujourdhui->day >= (int) config('tej.jour_rappel');
        $cle = 'tej-message:'.$mois.':'.($rappel ? 'rappel' : 'debut');
        $destinataires = User::permission(Permission::DepensesGerer->value)->pluck('email')->all();
        if ($destinataires !== [] && Cache::add($cle, true, $aujourdhui->addDays(70))) {
            Mail::to($destinataires)->queue(new DeclarationTejMail($mois, $certificats->count(),
                (int) $certificats->sum(fn ($c) => $c->paiement->montant->millimes), $raison, $rappel));
        }

        return self::SUCCESS;
    }
}
