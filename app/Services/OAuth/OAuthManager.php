<?php

namespace App\Services\OAuth;

use App\Models\SocialAccount;
use App\Services\Connectors\ConnectorManager;
use App\Services\Support\ApiEventLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Centre OAuth L5 : authorization code flow pour chaque plateforme sociale,
 * state anti-CSRF, tokens chiffres, verification des capacites reelles du
 * compte au moment de la connexion.
 *
 * Les URIs de callback a enregistrer dans les consoles developpeur sont
 * documentees dans docs/OAUTH_SETUP.md :
 *   http://l5.ytauto.local/social/{platform}/callback
 * (HTTPS si exige par le fournisseur : voir audit docs/API_AUTHENTICATION.md.)
 */
class OAuthManager
{
    public function __construct(
        private readonly ConnectorManager $connectors,
        private readonly ApiEventLogger $events,
    ) {
    }

    /** URL d'autorisation + state anti-CSRF (durée de vie 10 min). */
    public function buildAuthorizationRedirect(string $platform): array
    {
        $connector = $this->connectors->for($platform);
        $state = Str::random(40);
        Cache::put("l5_oauth_state_{$platform}", $state, 600);

        $url = $connector->oauthAuthorizeUrl($state);
        $this->events->log('oauth.'.$platform, 'authorize_redirect_built');

        return ['url' => $url, 'state' => $state];
    }

    /**
     * Retour de la plateforme : echange du code, enregistrement chiffre,
     * verification des capacites REELLES du compte.
     */
    public function handleCallback(string $platform, ?string $code, ?string $state, ?string $error): SocialAccount
    {
        $connector = $this->connectors->for($platform);

        if ($error !== null && $error !== '') {
            $this->events->log('oauth.'.$platform, 'callback_error', null, 'provider_error='.$error);
            throw new RuntimeException("Le fournisseur a renvoye une erreur d'autorisation : {$error}");
        }

        $expected = Cache::get("l5_oauth_state_{$platform}");
        if ($code === null || $code === '' || $state === null || $state === '' || ! hash_equals((string) $expected, (string) $state)) {
            $this->events->log('oauth.'.$platform, 'state_mismatch');
            throw new RuntimeException('Parametre state invalide ou manquant (protection anti-CSRF). Reconnectez le compte.');
        }
        Cache::forget("l5_oauth_state_{$platform}");

        $tokenSet = $connector->oauthExchangeCode($code);

        $account = SocialAccount::updateOrCreate(
            ['platform' => $platform, 'external_id' => $tokenSet['external_id']],
            [
                'label' => $tokenSet['label'] ?? $tokenSet['external_id'],
                'author_urn' => $tokenSet['author_urn'] ?? null,
                'scopes_granted' => $tokenSet['scopes'] ?? [],
                'token_expires_at' => $tokenSet['expires_at'] ?? null,
                'refresh_expires_at' => $tokenSet['refresh_expires_at'] ?? null,
                'status' => 'connected',
                'last_error' => null,
                'last_checked_at' => now(),
            ]
        );
        $account->setAccessToken($tokenSet['access_token']);
        if (! empty($tokenSet['refresh_token'])) {
            $account->setRefreshToken($tokenSet['refresh_token']);
        } else {
            $account->refresh_token = null;
        }
        $account->save();

        // Verification des capacites du compte (reellement constatees).
        $capabilities = $connector->verifyAccount($account);
        $account->capabilities = $capabilities;
        $account->last_checked_at = now();
        $account->save();

        $this->events->log('oauth.'.$platform, 'connected', null, json_encode([
            'external_id' => $tokenSet['external_id'],
            'capabilities' => $capabilities,
        ]));

        Log::info('[L5] Compte social connecte', ['platform' => $platform, 'external_id' => $tokenSet['external_id']]);

        return $account->refresh();
    }

    /** Renouvellement du token quand le fournisseur le permet (documente). */
    public function refreshAccount(SocialAccount $account): bool
    {
        $connector = $this->connectors->for($account->platform);
        try {
            $updated = $connector->oauthRefresh($account);
        } catch (\Throwable $e) {
            $this->events->log('oauth.'.$account->platform, 'refresh_failed', null, $e->getMessage());
            $account->status = 'expired';
            $account->last_error = mb_substr($e->getMessage(), 0, 500);
            $account->save();
            return false;
        }

        $account->setAccessToken($updated['access_token']);
        $account->token_expires_at = $updated['expires_at'] ?? null;
        if (! empty($updated['refresh_token'])) {
            $account->setRefreshToken($updated['refresh_token']);
            $account->refresh_expires_at = $updated['refresh_expires_at'] ?? $account->refresh_expires_at;
        }
        $account->status = 'connected';
        $account->last_error = null;
        $account->save();

        $this->events->log('oauth.'.$account->platform, 'refreshed');
        return true;
    }

    /**
     * Reponse API type 190/400/401 (token revoque/expire) => suspension
     * ISOLEE du connecteur : le compte passe en "expired", les campagnes
     * restent intactes, reconnexion possible sans toucher aux autres.
     */
    public function markAccountRevoked(SocialAccount $account, string $reason): void
    {
        $account->status = 'revoked';
        $account->last_error = mb_substr($reason, 0, 500);
        $account->save();
        $this->events->log('oauth.'.$account->platform, 'revoked_detected', null, $reason);
    }
}
