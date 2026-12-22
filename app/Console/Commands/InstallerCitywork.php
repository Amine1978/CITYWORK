<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Centre;
use App\Models\User;
use Database\Seeders\CharteSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Initialisation d'un serveur neuf (sans données de démonstration) : rôles et permissions,
 * fiche du centre, logo et charte officiels, premier compte administrateur.
 * Peut être relancée : les étapes déjà faites sont sautées.
 */
class InstallerCitywork extends Command
{
    protected $signature = 'citywork:installer
        {--nom= : Nom de l’administrateur}
        {--email= : E-mail de l’administrateur}
        {--generer : Génère un mot de passe aléatoire (affiché une seule fois)}';

    protected $description = 'Initialise CITYWORK en production : rôles, centre, charte et premier administrateur';

    public function handle(): int
    {
        $this->components->task(__('exploitation.installer.roles'), fn () => $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]) === 0);
        $this->components->task(__('exploitation.installer.centre'), fn () => Centre::current()->exists);
        $this->components->task(__('exploitation.installer.charte'), fn () => $this->callSilently('db:seed', ['--class' => CharteSeeder::class, '--force' => true]) === 0);

        $admins = User::query()->role(Role::Admin->value)->count();
        if ($admins > 0 && ! $this->option('email')) {
            $this->components->info(trans_choice('exploitation.installer.admins_exist', $admins, ['count' => $admins]));

            return self::SUCCESS;
        }

        if (! $this->input->isInteractive() && ! $this->option('email')) {
            $this->components->warn(__('exploitation.installer.no_admin'));

            return self::SUCCESS;
        }

        $nom = trim((string) ($this->option('nom') ?: $this->ask(__('exploitation.installer.ask_name'), 'Administrateur CITYWORK')));
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask(__('exploitation.installer.ask_email')))));
        $v = Validator::make(['nom' => $nom, 'email' => $email], [
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $erreur) {
                $this->components->error($erreur);
            }

            return self::FAILURE;
        }

        $genere = (bool) $this->option('generer');
        if ($genere) {
            $motDePasse = Str::password(16, symbols: false);
        } else {
            $motDePasse = (string) $this->secret(__('exploitation.installer.ask_password'));
            if ($motDePasse !== (string) $this->secret(__('exploitation.installer.ask_confirm'))) {
                $this->components->error(__('exploitation.installer.mismatch'));

                return self::FAILURE;
            }
            $vm = Validator::make(['password' => $motDePasse], ['password' => ['required', Password::defaults()]]);
            if ($vm->fails()) {
                $this->components->error($vm->errors()->first());

                return self::FAILURE;
            }
        }

        DB::transaction(function () use ($nom, $email, $motDePasse) {
            $user = User::query()->create(['name' => $nom, 'email' => $email, 'password' => $motDePasse]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole(Role::Admin->value);
            activity('utilisateurs')->performedOn($user)->log('Administrateur créé à l’installation');
        });

        $this->components->info(__('exploitation.installer.created', ['email' => $email]));
        if ($genere) {
            $this->components->twoColumnDetail(__('exploitation.installer.password'), $motDePasse);
            $this->components->warn(__('exploitation.installer.password_once'));
        }
        $this->line('  '.__('exploitation.installer.next_steps'));

        return self::SUCCESS;
    }
}
