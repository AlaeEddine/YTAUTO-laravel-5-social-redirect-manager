<?php

namespace Tests\Unit;

use App\Services\Editorial\EditorialTemplates;
use PHPUnit\Framework\TestCase;

/**
 * Tests des modeles editoriaux FR/AR : garde anti-invention stricte.
 * Une donnee absente du contexte ne doit JAMAIS apparaitre dans le contenu.
 */
class EditorialTemplatesTest extends TestCase
{
    private EditorialTemplates $templates;

    protected function setUp(): void
    {
        $this->templates = new EditorialTemplates();
    }

    public function test_hook_francais_avec_metier_reel(): void
    {
        $parts = $this->templates->build('fr', 'direct', ['title' => 'Développeur PHP'], ['title' => 'Vidéo']);
        $this->assertStringContainsString('Développeur PHP', $parts['hook']);
        $this->assertStringContainsString('Offre d\'emploi', $parts['hook']);
    }

    public function test_salaire_absent_aucun_salaire_invente(): void
    {
        $parts = $this->templates->build('fr', 'direct', ['title' => 'Comptable'], ['title' => 'V']);
        $body = implode(' ', $parts['body']);
        $this->assertStringNotContainsStringIgnoringCase('Salaire', $body);
        $this->assertStringNotContainsString('DH', $body);
    }

    public function test_darija_pas_une_traduction_mecanique(): void
    {
        $fr = $this->templates->build('fr', 'question', ['title' => 'Développeur'], ['title' => 'V']);
        $ar = $this->templates->build('ar', 'question', ['title' => 'Développeur'], ['title' => 'V']);
        $this->assertStringContainsString('Vous cherchez', $fr['hook']);
        $this->assertStringContainsString('واش كتقلب', $ar['hook']);
        $this->assertNotSame($fr['cta'], $ar['cta']);
    }

    public function test_hashtags_limites_et_reels(): void
    {
        $parts = $this->templates->build('fr', 'direct', ['title' => 'Chef de projet informatique', 'location' => 'Casablanca'], ['title' => 'V']);
        $this->assertLessThanOrEqual(4, count($parts['hashtags']));
        $this->assertContains('#EmploiMaroc', $parts['hashtags']);
    }

    public function test_champs_absents_omis(): void
    {
        $parts = $this->templates->build('fr', 'direct', ['title' => 'Analyste'], ['title' => 'V']);
        $body = implode(' ', $parts['body']);
        $this->assertStringNotContainsStringIgnoringCase('Entreprise', $body);
        $this->assertStringNotContainsStringIgnoringCase('Lieu', $body);
        $this->assertStringNotContainsStringIgnoringCase('Contrat', $body);
    }
}
