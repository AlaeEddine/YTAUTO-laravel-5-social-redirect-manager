<?php

namespace App\Jobs;

use App\Services\Publishing\PublishingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Publication des posts arrives a echeance. Les bornages (tentatives,
 * unconfirmed, reauth) sont geres par PublishingService : ce job ne
 * reenvoie JAMAIS aveuglement une publication non confirmee.
 */
class PublishSocialPost implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1; // bornage interne : le job lui-meme ne doit pas se rejouer

    public function __construct(public readonly ?int $postId = null)
    {
    }

    public function handle(PublishingService $publishing): void
    {
        if ($this->postId !== null) {
            $post = \App\Models\SocialPost::with(['account', 'campaign.video'])->find($this->postId);
            if ($post && in_array($post->status, [\App\Models\SocialPost::STATUS_SCHEDULED, \App\Models\SocialPost::STATUS_DRAFT], true)) {
                $publishing->publishPost($post);
            }
            return;
        }

        $publishing->publishDuePosts();
    }
}
