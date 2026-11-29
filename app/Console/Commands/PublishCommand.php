<?php

namespace App\Console\Commands;

use App\Models\SocialPost;
use Illuminate\Console\Command;
use Throwable;

class PublishCommand extends Command
{
    protected $signature = 'l5:publish {--post= : id d\'un post precis}';

    protected $description = 'Publie les posts arrives a echeance (confirmation API obligatoire)';

    public function handle(): int
    {
        $publishing = app(\App\Services\Publishing\PublishingService::class);

        if (($postId = $this->option('post')) !== null) {
            $post = SocialPost::with(['account', 'campaign.video'])->findOrFail((int) $postId);
            $result = $publishing->publishPost($post);
            $this->info(json_encode($result, JSON_UNESCAPED_UNICODE));
            return ($result['status'] ?? 'failed') === 'published' ? self::SUCCESS : self::FAILURE;
        }

        try {
            $results = $publishing->publishDuePosts();
            $this->table(
                ['Resultat', 'Nombre'],
                array_map(fn ($k, $v) => [$k, (string) $v], array_keys(array_diff_key($results, ['details' => true])), array_values(array_diff_key($results, ['details' => true])))
            );
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Erreur : '.$e->getMessage());
            return self::FAILURE;
        }
    }
}
