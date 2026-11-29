<?php

namespace App\Services\Support;

use App\Models\ApiEvent;

/**
 * Journalisation des evenements API (OAuth, connecteurs) avec expurgation
 * systematique des secrets : tokens, codes d'application, refresh tokens,
 * mots de passe, cookies d'autorisation.
 */
class ApiEventLogger
{
    private const SECRET_PATTERNS = [
        '/access_token[=:"\'&\s]+([A-Za-z0-9._\-]{8,})/i' => 'access_token=[EXPURGE]',
        '/refresh_token[=:"\'&\s]+([A-Za-z0-9._\-]{8,})/i' => 'refresh_token=[EXPURGE]',
        '/client_secret[=:"\'&\s]+([A-Za-z0-9._\-]{8,})/i' => 'client_secret=[EXPURGE]',
        '/app_secret[=:"\'&\s]+([A-Za-z0-9._\-]{8,})/i' => 'app_secret=[EXPURGE]',
        '/code=([A-Za-z0-9._\-]{16,})/' => 'code=[EXPURGE]',
        '/Bearer\s+[A-Za-z0-9._\-]{8,}/i' => 'Bearer [EXPURGE]',
        '/EAAG[A-Za-z0-9]{10,}/' => '[TOKEN_FACEBOOK_EXPURGE]',
        '/(?i)password[=:"\'&\s]+\S+/' => 'password=[EXPURGE]',
    ];

    public function log(string $scope, string $event, ?int $httpStatus = null, ?string $context = null): void
    {
        ApiEvent::create([
            'scope' => substr($scope, 0, 64),
            'event' => substr($event, 0, 64),
            'http_status' => $httpStatus,
            'context' => $context !== null ? $this->redact(substr($context, 0, 4000)) : null,
            'created_at' => now(),
        ]);
    }

    /** Expurge toute trace de secret d'un texte (requete, reponse, erreur). */
    public function redact(string $text): string
    {
        foreach (self::SECRET_PATTERNS as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text);
        }
        return $text;
    }
}
