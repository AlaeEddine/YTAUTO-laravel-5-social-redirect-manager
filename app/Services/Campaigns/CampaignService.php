<?php

namespace App\Services\Campaigns;

use App\Models\Campaign;
use App\Models\Video;
use App\Services\Publication\L4PublicationReader;
use App\Services\Publication\VideoEligibilityService;
use App\Services\Publication\VideoOfferResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * CampaignService : creation idempotente d'une campagne par video publiee.
 * Une SECONDE synchronisation ne cree jamais de doublon (unique upload_id).
 */
class CampaignService
{
    public function __construct(
        private readonly L4PublicationReader $reader,
        private readonly VideoEligibilityService $eligibility,
        private readonly VideoOfferResolver $offerResolver,
    ) {
    }

    /**
     * Enregistre la video detectee et cree la campagne si necessaire.
     *
     * @return array{action: string, video_id: int, campaign_id: int|null, reasons: string[]}
     */
    public function registerPublishedUpload(object $upload): array
    {
        $reasons = [];

        $evaluation = $this->eligibility->evaluate($upload);
        $channel = $evaluation['channel'];
        $channelCode = strtolower((string) ($channel->code ?? ''));

        $resolutionStatus = $this->eligibility->resolutionStatus($upload);

        // 1) Registre video (idempotent sur upload_id).
        $video = Video::updateOrCreate(
            ['upload_id' => (int) $upload->id],
            [
                'narration_job_id' => $upload->narration_job_id ?? null,
                'channel_code' => $channelCode ?: 'fr',
                'language' => $this->eligibility->resolveLanguage($upload, $channel),
                'youtube_video_id' => $upload->youtube_video_id ?? null,
                'youtube_url' => $upload->youtube_url ?? null,
                'title' => $upload->title ?? null,
                'thumbnail_path' => $upload->thumbnail_path_l3 ?? null,
                'resolution_status' => $resolutionStatus,
                'first_seen_at' => now(),
                'last_checked_at' => now(),
                'meta' => [
                    'privacy' => $upload->privacy ?? null,
                    'published_at' => $upload->published_at ?? null,
                    'l4_created_at' => $upload->created_at ?? null,
                ],
            ]
        );

        // 2) Campagne : uniquement si la destination est confirmee et eligible.
        if (! $evaluation['eligible']) {
            $this->logInfo('Video non eligible', ['upload_id' => $upload->id, 'reasons' => $evaluation['reasons']]);
            return [
                'action' => 'registered_not_eligible',
                'video_id' => $video->id,
                'campaign_id' => null,
                'reasons' => $evaluation['reasons'],
            ];
        }

        $existing = Campaign::where('upload_id', (int) $upload->id)->first();
        if ($existing) {
            return ['action' => 'already_known', 'video_id' => $video->id, 'campaign_id' => $existing->id, 'reasons' => []];
        }

        // 3) Contexte editorial (offre reelle) - peut echouer proprement.
        $offer = $this->offerResolver->resolve($upload, $channel);

        $campaign = Campaign::create([
            'upload_id' => (int) $upload->id,
            'video_id' => $video->id,
            'channel_code' => $channelCode ?: 'fr',
            'language' => $video->language,
            'status' => 'active',
            'editorial_context' => $offer['context'],
            'offer_resolved_at' => $offer['found'] ? now() : null,
            'activated_at' => now(),
        ]);

        $this->logInfo('Campagne creee', ['campaign_id' => $campaign->id, 'upload_id' => $upload->id, 'channel' => $channelCode, 'offer_found' => $offer['found']]);

        return [
            'action' => 'campaign_created',
            'video_id' => $video->id,
            'campaign_id' => $campaign->id,
            'reasons' => $offer['found'] ? [] : ['Contexte offre non resolu : contenu base sur les metadonnees reelles de la video uniquement.'],
        ];
    }

    /**
     * Re-resolution d'URL : la video dont l'URL vient d'apparaitre chez L4
     * devient eligible. Recharge les metadonnees L4, puis cree la campagne.
     */
    public function refreshVideoFromL4(int $uploadId): array
    {
        $upload = $this->reader->uploadById($uploadId);
        if (! $upload) {
            return ['action' => 'upload_disappeared', 'video_id' => 0, 'campaign_id' => null, 'reasons' => ['l4_uploads.'.$uploadId.' introuvable.']];
        }
        return $this->registerPublishedUpload($upload);
    }

    private function logInfo(string $message, array $context): void
    {
        Log::info('[L5] '.$message, $context);
    }
}
