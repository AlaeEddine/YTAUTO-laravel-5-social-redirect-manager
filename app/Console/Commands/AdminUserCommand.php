<?php

namespace App\Console\Commands;

use App\Models\L5User;
use Illuminate\Console\Command;

class AdminUserCommand extends Command
{
    protected $signature = 'l5:admin:user {--email= : email de l\'utilisateur} {--name= : nom affiche} {--password= : mot de passe (sinon genere et affiche)}';

    protected $description = 'Cree ou met a jour l\'utilisateur du dashboard L5';

    public function handle(): int
    {
        $email = $this->option('email') ?? $this->ask('Email de l\'utilisateur L5');
        $name = $this->option('name') ?? $this->ask('Nom affiche', 'Operateur L5');
        $password = $this->option('password') ?? $this->secret('Mot de passe (vide = genere automatiquement)') ?: \Illuminate\Support\Str::random(16);

        $user = L5User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => $password]
        );

        $this->info("Utilisateur L5 enregistre : {$user->email}");
        if (! $this->option('password')) {
            $this->warn("Mot de passe genere : {$password} (conservez-le, il n'est pas re-affichable).");
        }

        return self::SUCCESS;
    }
}
