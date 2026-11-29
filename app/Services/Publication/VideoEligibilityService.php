<?php

namespace App\Services\Publication;

use App\Models\Video;
use App\Services\Publication\L4PublicationReader as Reader;

/**
 * Determiner si une video L4 est ELIGIBLE a une campagne L5 :
 *  - statut reellement publie (liste configurable) ;
 *  - identifiant YouTube present ;
 *  - URL verifiee (ou resolution en attente) ;
 *  - chaine active et langue metier fiable (jamais deduite du titre).
 */
class VideoEligibilityService
{
    public function __construct(private readonly Reader $reader)
    {
    }

    /**
     * @return array{eligible: bool, reasons: string[], channel: object|null}
     */
    public function evaluate(object $upload): array
    {
        $reasons = [];

        $channel = $upload->channel_id ? $this->reader->channelById((int) $upload->channel_id) : null;

        if (! $channel) {
            $reasons[] = 'Chaine L4 introuvable.';
        } else {
            if (! (int) $channel->is_active) {
                $reasons[] = 'Chaine L4 inactive.';
            }
            $code = strtolower((string) ($channel->code ?? ''));
            if (! in_array($code, ['fr', 'ar'], true)) {
                $reasons[] = "Code de chaine inattendu : {$code} (metier : FR/AR uniquement).";
            }
        }

        if (empty($upload->youtube_video_id)) {
            $reasons[] = 'youtube_video_id absent.';
        }

        if (empty($upload->youtube_url)) {
            $reasons[] = 'youtube_url non resolue (etat: awaiting_url).';
        }

        if (! in_array($upload->privacy ?? '', (array) config('ytauto.l4.valid_privacy', ['public']), true)) {
            $reasons[] = 'Visibilite non publique.';
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
            'channel' => $channel,
        ];
    }

    /**
     * Priorite de resolution : l'URL ne se fabrique JAMAIS a partir d'un id
     * suppose. Elle est lue dans L4 (youtube_url). Si l'id existe sans URL,
     * la video reste en attente et sera resolue par la file dediee.
     */
    public function resolutionStatus(object $upload): string
    {
        if (! empty($upload->youtube_url)) {
            return 'resolved';
        }
        if (! empty($upload->youtube_video_id)) {
            return 'awaiting_url';
        }
        return 'pending';
    }

    /**
     * Langue metier fiable : celle de l4_uploads.language (croisee avec la
     * chaine L4). Interdit : deviner la langue depuis le titre ou le contenu.
     */
    public function resolveLanguage(object $upload, ?object $channel): ?string
    {
        $fromChannel = $channel?->default_language ?? null;
        $fromUpload = $upload->language ?? null;

        $lang = $fromUpload ?: $fromChannel;
        return $lang !== null ? strtolower(substr((string) $lang, 0, 2)) : null;
    }
}
