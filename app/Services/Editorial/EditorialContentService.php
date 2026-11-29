<?php

namespace App\Services\Editorial;

use App\Models\Campaign;
use App\Services\Publication\VideoOfferResolver;

/**
 * Assemblage du contenu final par (langue, plateforme, variante) avec :
 *  - limites de format PAR PLATEFORME (issues de l'audit documentaire,
 *    voir docs/API_CAPABILITY_MATRIX.md) ;
 *  - lien principal = VIDEO YOUTUBE (regle §6.2), tracking si disponible ;
 *  - garde anti-invention : les champs absents ne sont pas compenses.
 */
class EditorialContentService
{
    /** Limites documentees par plateforme (audit 2026-11). */
    private const PLATFORM_LIMITS = [
        'facebook' => ['text' => 5000, 'hashtags' => 10],
        'instagram' => ['text' => 2200, 'hashtags' => 30],
        'tiktok' => ['title' => 90, 'text' => 4000, 'hashtags' => 30],
        'linkedin' => ['text' => 2900, 'hashtags' => 6],
    ];

    public function __construct(
        private readonly EditorialTemplates $templates,
        private readonly VideoOfferResolver $offerResolver,
    ) {
    }

    /**
     * @return array{content_text: string, link_url: string, link_type: string, variant_tag: string}
     */
    public function buildPostContent(Campaign $campaign, string $platform, string $variantTag, ?string $trackingUrl = null): array
    {
        $locale = $campaign->language === 'ar' ? 'ar' : 'fr';
        $ctx = $campaign->editorial_context ?? [];
        $ctx['human_salary'] = $this->offerResolver->humanSalary($ctx);

        $video = [
            'title' => $campaign->video?->title,
            'url' => $campaign->video?->youtube_url,
        ];

        // Variante "salaire" : requise par une donnee REELLE ; sinon repli
        // sur la variante "direct" (documente dans le post).
        if ($variantTag === 'salaire' && $ctx['human_salary'] === null) {
            $variantTag = 'direct';
        }

        $parts = $this->templates->build($locale, $variantTag, $ctx, $video);

        // Lien principal : la VIDEO (jamais l'URL de l'offre d'origine).
        $linkType = 'direct';
        $linkUrl = (string) $video['url'];
        if ($trackingUrl !== null) {
            $linkType = 'tracking';
            $linkUrl = $trackingUrl;
        }

        $content = $this->assemble($platform, $locale, $parts, $linkUrl);

        return [
            'content_text' => $content,
            'link_url' => $linkUrl,
            'link_type' => $linkType,
            'variant_tag' => $variantTag,
        ];
    }

    private function assemble(string $platform, string $locale, array $parts, string $linkUrl): string
    {
        $lines = [$parts['hook'], ...$parts['body'], '', $parts['cta'], $linkUrl];

        $tags = $parts['hashtags'];
        if ($tags !== []) {
            $lines[] = '';
            $lines[] = implode(' ', $tags);
        }

        $text = trim(implode("\n", $lines));

        // Limites documentees : troncature en FIN de texte (hashtags d'abord),
        // le lien est toujours preserve.
        $limitKey = ($platform === 'tiktok') ? 'text' : 'text';
        $limit = self::PLATFORM_LIMITS[$platform][$limitKey] ?? 3000;

        if (mb_strlen($text) > $limit) {
            $hashtagLine = ' '.implode(' ', $parts['hashtags']);
            $core = trim(mb_substr($text, 0, max(1, $limit - mb_strlen($hashtagLine) - 5)));
            $text = $core."\n".$hashtagLine;
            if (mb_strlen($text) > $limit) {
                $text = mb_substr($text, 0, $limit);
            }
        }

        return $text;
    }

    public function platformLimits(string $platform): array
    {
        return self::PLATFORM_LIMITS[$platform] ?? ['text' => 3000];
    }

    public function availableVariants(Campaign $campaign): array
    {
        $configured = (array) config('ytauto.editorial.variant_tags', ['direct', 'question', 'salaire']);
        $ctx = $campaign->editorial_context ?? [];
        if ($this->offerResolver->humanSalary($ctx) === null) {
            $configured = array_values(array_diff($configured, ['salaire']));
        }
        return $configured;
    }
}
