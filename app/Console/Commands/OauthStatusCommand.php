<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use Illuminate\Console\Command;

class OauthStatusCommand extends Command
{
    protected $signature = 'l5:oauth:status';

    protected $description = 'Etat OAuth de chaque compte social (tokens, expiration, capacites)';

    public function handle(): int
    {
        $accounts = SocialAccount::orderBy('platform')->get();

        if ($accounts->isEmpty()) {
            $this->warn('Aucun compte social connecte. Utilisez le dashboard (Comptes > Connecter).');
            return self::SUCCESS;
        }

        $rows = [];
        foreach ($accounts as $account) {
            $rows[] = [
                $account->platform,
                $account->label,
                $account->status,
                $account->token_expires_at?->format('Y-m-d H:i') ?? 'sans expiration documentee',
                $account->external_id,
                implode(',', array_keys(array_filter($account->capabilities ?? []))) ?: '-',
                mb_substr((string) ($account->last_error ?? ''), 0, 40),
            ];
        }

        $this->table(['Plateforme', 'Compte', 'Statut', 'Expiration token', 'ID externe', 'Capacites', 'Erreur'], $rows);

        return self::SUCCESS;
    }
}
