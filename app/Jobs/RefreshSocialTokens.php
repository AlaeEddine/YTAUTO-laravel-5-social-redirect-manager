<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use App\Services\OAuth\OAuthManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Renouvellement OAuth des comptes dont le token approche l'expiration
 * (plateformes documentant un refresh : Instagram, TikTok, LinkedIn MDP).
 * Les comptes non renouvelables restent intacts (donnees conservees),
 * proposes a la reconnexion via le dashboard.
 */
class RefreshSocialTokens implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function handle(OAuthManager $oauth): void
    {
        $accounts = SocialAccount::where('status', 'connected')
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', now()->addDay())
            ->get();

        foreach ($accounts as $account) {
            $refreshed = $oauth->refreshAccount($account);
            Log::info('[L5] Refresh token', [
                'platform' => $account->platform,
                'account' => $account->external_id,
                'result' => $refreshed ? 'succes' : 'echec/reconnexion',
            ]);
        }
    }
}
