<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Editorial\EditorialContentService;
use App\Services\Editorial\LlmVariantService;
use App\Services\Scheduling\PublicationScheduler;
use App\Services\Tracking\TrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generation des publications d'une campagne (par compte connecte
 * compatible langue). Idempotence : cle unique (campagne, compte, variante).
 */
class GeneratePostContent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(public readonly int $campaignId)
    {
    }

    public function handle(
        EditorialContentService $editorial,
        LlmVariantService $llm,
        PublicationScheduler $scheduler,
        TrackingService $tracking,
    ): void {
        $campaign = Campaign::with('video')->find($this->campaignId);
        if (! $campaign || ! $campaign->canGeneratePosts()) {
            return;
        }

        $locale = $campaign->language === 'ar' ? 'ar' : 'fr';

        // Comptes connectes dont la plateforme est configuree ; le ciblage
        // linguistique suit le compte (locale) si renseigne.
        $accounts = SocialAccount::where('status', 'connected')
            ->where(function ($q) use ($locale) {
                $q->whereNull('locale')->orWhere('locale', $locale);
            })
            ->get();

        $variants = $editorial->availableVariants($campaign);
        $created = 0;

        foreach ($accounts as $account) {
            $connector = app(\App\Services\Connectors\ConnectorManager::class)->for($account->platform);

            // Capacite de publication texte/image requise.
            $caps = $connector->capabilities();
            if (! ($caps['publish_text'] === true || $caps['publish_text'] === 'photo_only')) {
                continue;
            }

            $variantTag = $variants[$created % count($variants)] ?? 'direct';

            $idempotencyKey = 'l5|'.$campaign->id.'|'.$account->id.'|'.$variantTag;

            $exists = SocialPost::where('idempotency_key', $idempotencyKey)->exists();
            if ($exists) {
                continue;
            }

            // Lien de tracking (si disponible) : cree AVANT la generation.
            // Le lien est cree avec le post => deux etapes :
            $draft = new SocialPost([
                'campaign_id' => $campaign->id,
                'account_id' => $account->id,
                'platform' => $account->platform,
                'locale' => $locale,
                'variant_tag' => $variantTag,
                'content_text' => '',      // genere ensuite
                'link_type' => 'direct',
                'link_url' => $campaign->video->youtube_url,
                'status' => SocialPost::STATUS_DRAFT,
                'idempotency_key' => $idempotencyKey,
            ]);
            $draft->save();

            $trackingLink = $tracking->createLinkForPost($draft);
            $trackingUrl = $trackingLink !== null ? $tracking->trackingUrl($trackingLink) : null;

            // Contenu : deterministe par defaut ; variante LLM optionnelle.
            $built = $editorial->buildPostContent($campaign, $account->platform, $variantTag, $trackingUrl);

            if (config('ytauto.editorial.use_llm') && $llm->isConfigured()) {
                $ctx = $campaign->editorial_context ?? [];
                $llmText = $llm->generateVariant(
                    $locale,
                    $variantTag,
                    $ctx,
                    ['title' => $campaign->video?->title, 'url' => $campaign->video?->youtube_url],
                    $built['link_url']
                );
                if ($llmText !== null) {
                    $built['content_text'] = $llmText;
                }
            }

            $draft->content_text = $built['content_text'];
            $draft->link_url = $built['link_url'];
            $draft->link_type = $built['link_type'];

            // Programmation L5 propre (slots + espacement).
            $draft->status = SocialPost::STATUS_SCHEDULED;
            $draft->scheduled_at = $scheduler->computeNextSlot($draft, $account);
            $draft->save();

            $created++;
        }

        Log::info('[L5] Contenu genere', [
            'campaign_id' => $campaign->id,
            'accounts_examined' => $accounts->count(),
            'posts_created' => $created,
            'variants' => $variants,
        ]);
    }
}
