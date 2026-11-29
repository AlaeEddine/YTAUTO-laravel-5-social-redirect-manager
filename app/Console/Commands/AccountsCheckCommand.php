<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use App\Services\Connectors\ConnectorManager;
use Illuminate\Console\Command;

/**
 * l5:accounts:check - sante des comptes connectes (verifiee contre les
 * APIs : page/taches Facebook, profil Instagram, user TikTok, organisation
 * LinkedIn). Suspend ISOLEMENT un compte defectueux ; ne modifie jamais
 * les campagnes ni les autres comptes.
 */
class AccountsCheckCommand extends Command
{
    protected $signature = 'l5:accounts:check';

    protected $description = 'Verifie la sante de chaque compte social connecte';

    public function handle(ConnectorManager $connectors): int
    {
        $accounts = SocialAccount::all();
        if ($accounts->isEmpty()) {
            $this->warn('Aucun compte social connecte.');
            return self::SUCCESS;
        }

        $problems = 0;
        foreach ($accounts as $account) {
            $connector = $connectors->for($account->platform);
            $health = $connector->checkHealth($account);
            $account->last_checked_at = now();

            if ($health['ok']) {
                $account->status = 'connected';
                $account->last_error = null;
                $this->info("[OK] {$account->platform} : {$account->label}");
            } else {
                $problems++;
                $needsReauth = $health['needs_reauth'] ?? false;
                $account->status = $needsReauth ? 'revoked' : 'error';
                $account->last_error = $health['reason'] ?? 'verifie';
                $this->warn("[KO] {$account->platform} : {$account->label} ({$health['reason']})".($needsReauth ? ' - RECONNEXION REQUISE' : ''));
            }

            // Rafraichissement des capacites constatees.
            if ($health['ok']) {
                $account->capabilities = $connector->verifyAccount($account);
            }
            $account->save();
        }

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
