<?php

namespace App\Console\Commands;

use App\Models\SocialPost;
use App\Services\Publishing\PublishingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * l5:retry - reprise des publications en echec / non confirmees.
 * Les posts "unconfirmed" sont d'abord VERIFIES (recherche chez le
 * fournisseur) : jamais de renvoi aveugle. Les posts echoues bornes sont
 * reprogrammes avec un plafond global de tentatives.
 */
class RetryCommand extends Command
{
    protected $signature = 'l5:retry {--limit=10 : nombre maximum de posts}';

    protected $description = 'Reprise securisee des publications echouees ou non confirmees';

    public function handle(PublishingService $publishing): int
    {
        $limit = (int) $this->option('limit');
        $maxAttempts = (int) config('ytauto.publish.max_attempts', 5);

        // 1) Verification des "unconfirmed" (reponse perdue).
        $unconfirmed = SocialPost::where('status', SocialPost::STATUS_UNCONFIRMED)->limit($limit)->get();
        foreach ($unconfirmed as $post) {
            $result = $publishing->verifyUnconfirmedPost($post);
            $this->line("Post #{$post->id} ({$post->platform}) : {$result['status']} - {$result['reason'] ?? ''}");
        }

        // 2) Reprogrammation des echecs non bornes.
        $failed = SocialPost::where('status', SocialPost::STATUS_FAILED)
            ->where('attempts', '<', $maxAttempts)
            ->limit($limit)
            ->get();
        foreach ($failed as $post) {
            $post->status = SocialPost::STATUS_SCHEDULED;
            $post->scheduled_at = now()->addMinutes(15);
            $post->save();
            $this->line("Post #{$post->id} reprogramme (tentative ".((int) $post->attempts + 1)."/{$maxAttempts}).");
        }

        // 3) Publication immediate des posts dus (y compris reprogrammes).
        Artisan::call('l5:publish');
        $this->line(Artisan::output());

        return self::SUCCESS;
    }
}
