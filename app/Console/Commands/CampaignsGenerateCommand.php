<?php

namespace App\Console\Commands;

use App\Jobs\GeneratePostContent;
use App\Models\Campaign;
use Illuminate\Console\Command;

class CampaignsGenerateCommand extends Command
{
    protected $signature = 'l5:campaigns:generate {--campaign= : id d\'une campagne precise}';

    protected $description = 'Genere les publications (contenu + scheduling L5) des campagnes actives';

    public function handle(): int
    {
        $campaignId = $this->option('campaign');

        if ($campaignId !== null) {
            $campaign = Campaign::findOrFail((int) $campaignId);
            GeneratePostContent::dispatchSync((int) $campaign->id);
            $this->info("Contenu genere pour la campagne {$campaign->id}.");
            return self::SUCCESS;
        }

        $campaigns = Campaign::whereIn('status', ['active', 'paused'])->get();
        $count = 0;
        foreach ($campaigns as $campaign) {
            if ($campaign->canGeneratePosts()) {
                GeneratePostContent::dispatchSync((int) $campaign->id);
                $count++;
            }
        }

        $this->info("{$count} campagne(s) traitee(s) (generation idempotente).");
        return self::SUCCESS;
    }
}
