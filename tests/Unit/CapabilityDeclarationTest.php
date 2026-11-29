<?php

namespace Tests\Unit;

use App\Services\Connectors\FacebookConnector;
use App\Services\Connectors\InstagramConnector;
use App\Services\Connectors\LinkedInConnector;
use App\Services\Connectors\TikTokConnector;
use PHPUnit\Framework\TestCase;

/**
 * Verifie que les capacites DECLAREES correspondent aux faits documentes
 * par l'audit (docs/API_CAPABILITY_MATRIX.md) : aucune capacite simulee.
 */
class CapabilityDeclarationTest extends TestCase
{
    public function test_facebook_declare_un_lien_cliquable_documente(): void
    {
        $caps = (new FacebookConnector())->capabilities();
        $this->assertTrue($caps['publish_text']);
        $this->assertTrue($caps['clickable_link']);
        $this->assertTrue($caps['read_metrics']);
    }

    public function test_instagram_ne_declare_pas_de_lien_cliquable(): void
    {
        $caps = (new InstagramConnector())->capabilities();
        $this->assertTrue($caps['publish_text']);
        $this->assertFalse($caps['clickable_link']); // legende : non cliquable (regle §6.6)
        $this->assertTrue($caps['bio_link_strategy']);
    }

    public function test_tiktok_ne_declare_pas_de_lien_cliquable(): void
    {
        $caps = (new TikTokConnector())->capabilities();
        $this->assertFalse($caps['clickable_link']);
        $this->assertTrue($caps['bio_link_strategy']);
        $this->assertTrue($caps['requires_app_audit']);
    }

    public function test_linkedin_declare_un_lien_cliquable(): void
    {
        $caps = (new LinkedInConnector())->capabilities();
        $this->assertTrue($caps['publish_text']);
        $this->assertTrue($caps['clickable_link']);
        $this->assertFalse($caps['api_scheduling']); // non documente
    }

    public function test_tous_les_connecteurs_existent_et_sont_reels(): void
    {
        $manager = new \App\Services\Connectors\ConnectorManager(
            new FacebookConnector(),
            new InstagramConnector(),
            new TikTokConnector(),
            new LinkedInConnector(),
            new \App\Services\Support\ApiEventLogger(),
        );
        $this->assertSame(['facebook', 'instagram', 'tiktok', 'linkedin'], $manager->platforms());
        foreach ($manager->platforms() as $platform) {
            $this->assertNotEmpty($manager->for($platform)->capabilities());
        }
    }
}
