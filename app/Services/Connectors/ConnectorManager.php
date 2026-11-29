<?php

namespace App\Services\Connectors;

use App\Models\SocialAccount;
use App\Services\Support\ApiEventLogger;
use InvalidArgumentException;

/**
 * Registre des connecteurs par plateforme. Aucun connecteur fictif : chaque
 * plateforme exposee possede une implementation reelle documentee. Les
 * plateformes non configurees sont signalees explicitement.
 */
class ConnectorManager
{
    private const PLATFORMS = ['facebook', 'instagram', 'tiktok', 'linkedin'];

    public function __construct(
        private readonly FacebookConnector $facebook,
        private readonly InstagramConnector $instagram,
        private readonly TikTokConnector $tiktok,
        private readonly LinkedInConnector $linkedin,
        private readonly ApiEventLogger $events,
    ) {
    }

    public function platforms(): array
    {
        return self::PLATFORMS;
    }

    public function isConfigured(string $platform): bool
    {
        return (bool) config("ytauto.connectors.{$platform}.enabled")
            && $this->hasCredentials($platform);
    }

    public function for(string $platform): ConnectorInterface
    {
        return match ($platform) {
            'facebook' => $this->facebook,
            'instagram' => $this->instagram,
            'tiktok' => $this->tiktok,
            'linkedin' => $this->linkedin,
            default => throw new InvalidArgumentException("Plateforme inconnue : {$platform}"),
        };
    }

    /** Matrice des capacites documentees par plateforme (source : audit). */
    public function capabilityMatrix(): array
    {
        $matrix = [];
        foreach (self::PLATFORMS as $platform) {
            $connector = $this->for($platform);
            $matrix[$platform] = [
                'configured' => $this->isConfigured($platform),
                'capabilities' => $connector->capabilities(),
            ];
        }
        return $matrix;
    }

    private function hasCredentials(string $platform): bool
    {
        $conf = (array) config("ytauto.connectors.{$platform}");
        foreach (['app_id', 'client_key', 'client_id'] as $key) {
            if (! empty($conf[$key])) {
                return true;
            }
        }
        return false;
    }
}
