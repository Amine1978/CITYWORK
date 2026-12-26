<?php

namespace App\Providers;

use App\Listeners\RecordLogin;
use App\Services\Direction\ChiffreAffaires;
use App\Services\Direction\Encours;
use App\Services\Direction\Exploitation;
use App\Services\Direction\Objectifs;
use App\Services\Direction\RapportDirection;
use App\Services\Direction\Resultat;
use App\Services\Direction\RevenuRecurrent;
use App\Services\Dossiers;
use App\Services\Sauvegardes\BaseDeDonnees;
use App\Services\Sauvegardes\MysqlBase;
use App\Support\Money;
use App\Support\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Dossiers : catalogue des pièces et formules de domiciliation lus une fois par requête.
        $this->app->scoped(Dossiers::class);
        // Sauvegardes : export et import de la base par mysqldump / mysql.
        $this->app->bind(BaseDeDonnees::class, MysqlBase::class);
    }

    public function boot(): void
    {
        // Paramètres réglés dans l'interface : ils remplacent config/citywork.php.
        Parametres::appliquer();
        Queue::before(fn () => Parametres::appliquer());

        // Direction : les analyses partagent le même revenu récurrent (contrats lus une fois).
        $this->app->bind(RapportDirection::class, function ($app) {
            $recurrent = new RevenuRecurrent;

            return new RapportDirection(
                $app->make(ChiffreAffaires::class),
                $recurrent,
                $app->makeWith(Encours::class, ['recurrent' => $recurrent]),
                $app->makeWith(Exploitation::class, ['recurrent' => $recurrent]),
                $app->makeWith(Objectifs::class, ['recurrent' => $recurrent]),
                $app->make(Resultat::class),
            );
        });

        // Dates immuables, en français.
        Date::use(CarbonImmutable::class);
        CarbonImmutable::setLocale('fr');

        // Garde-fous Eloquent hors production : chargement paresseux (N+1) et attributs non remplissables.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Interdit les commandes destructrices en production (migrate:fresh, db:wipe…).
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Derrière HTTPS en production : liens, redirections et liens signés en https.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        Event::listen(Login::class, [RecordLogin::class, 'handleLogin']);
        Event::listen(Failed::class, [RecordLogin::class, 'handleFailed']);
        Event::listen(Logout::class, [RecordLogin::class, 'handleLogout']);

        // @money($millimesOuMoney) et @date($date) dans les vues.
        Blade::directive('money', fn (string $expr) => "<?php echo e(\\App\\Support\\Fmt::money({$expr})); ?>");
        Blade::directive('date', fn (string $expr) => "<?php echo e(\\App\\Support\\Fmt::date({$expr})); ?>");
        Blade::stringable(Money::class, fn (Money $m) => $m->format());

    }
}
