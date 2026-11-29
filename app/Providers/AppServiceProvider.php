<?php

namespace App\Providers;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;

class AppServiceProvider extends ServiceProvider
{
    /**
     * L5 - Social Redirect Manager : bootstrap applicatif.
     *
     * Responsabilites :
     *  - charger les migrations isolees (database/migrations/l5, repository l5_migrations) ;
     *  - installer la garde d'ecriture DB (aucune ecriture hors tables l5_*) ;
     *  - enregistrer les services du domaine.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\Publication\L4PublicationReader::class);
        $this->app->singleton(\App\Services\Publication\VideoEligibilityService::class);
        $this->app->singleton(\App\Services\Publication\VideoOfferResolver::class);
        $this->app->singleton(\App\Services\Campaigns\CampaignService::class);
        $this->app->singleton(\App\Services\Editorial\EditorialContentService::class);
        $this->app->singleton(\App\Services\OAuth\OAuthManager::class);
        $this->app->singleton(\App\Services\Connectors\ConnectorManager::class);
        $this->app->singleton(\App\Services\Tracking\TrackingService::class);
        $this->app->singleton(\App\Services\Scheduling\PublicationScheduler::class);
        $this->app->singleton(\App\Services\State\L5State::class);
        $this->app->singleton(\App\Services\Support\ApiEventLogger::class);

        // Connecteurs par plateforme (registre resolu par ConnectorManager).
        $this->app->singleton(\App\Services\Connectors\FacebookConnector::class);
        $this->app->singleton(\App\Services\Connectors\LinkedInConnector::class);
        $this->app->singleton(\App\Services\Connectors\InstagramConnector::class);
        $this->app->singleton(\App\Services\Connectors\TikTokConnector::class);
    }

    public function boot(): void
    {
        // Migrations isolees L5 : uniquement les fichiers de database/migrations/l5,
        // suivies dans la table l5_migrations (config/database.php).
        $this->loadMigrationsFrom(database_path('migrations/l5'));

        if ($this->app->environment('local')) {
            Model::preventLazyLoading(! $this->app->isProduction());
        }

        $this->installWriteGuard();
    }

    /**
     * Garde d'ecriture : toute requete SQL en ecriture (insert/update/delete/
     * replace/alter/drop/truncate) ne visant QUE des tables l5_* est acceptee ;
     * toute autre cible est bloquee (mode "block") ou journalisee (mode "log").
     *
     * Exceptions internes legitimes : aucune (sessions/cache = drivers fichier).
     */
    private function installWriteGuard(): void
    {
        $mode = config('ytauto.write_guard', 'block');
        if ($mode === 'off') {
            return;
        }

        DB::listen(function ($query) use ($mode) {
            $sql = strtoupper(trim($query->sql));
            $writeWords = ['INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP', 'TRUNCATE', 'CREATE'];
            $isWrite = false;
            foreach ($writeWords as $word) {
                if (str_starts_with($sql, $word)) {
                    $isWrite = true;
                    break;
                }
            }
            if (! $isWrite) {
                return;
            }

            $tables = $this->extractTableNames($query->sql);

            foreach ($tables as $table) {
                $clean = strtolower(trim($table, "` \t\n\r\x0B"));
                if ($clean === '') {
                    continue;
                }
                if (! str_starts_with($clean, 'l5_')) {
                    $message = "[GARDE ECRITURE L5] Requete d'ecriture refusee sur table non autorisee : {$clean} (SQL : {$query->sql})";
                    Log::critical($message);
                    if ($mode === 'block') {
                        throw new \RuntimeException($message);
                    }
                }
            }
        });
    }

    /**
     * Extrait les noms de tables d'une requete SQL (heuristique volontairement
     * conservatrice : mieux vaut faux positif que faux negatif).
     */
    private function extractTableNames(string $sql): array
    {
        $patterns = [
            '/\b(?:INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?([a-zA-Z0-9_.]+)`?/i',
            '/\b(?:ALTER\s+TABLE|DROP\s+TABLE|TRUNCATE(?:\s+TABLE)?|CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?)\s+`?([a-zA-Z0-9_.]+)`?/i',
            '/\bFROM\s+([a-zA-Z0-9_.]+)\s+(?:FOR\s+UPDATE|LOCK\s+IN)/i',
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $sql, $matches)) {
                foreach ($matches[1] as $name) {
                    // Distingue table et alias : garde seulement le premier token.
                    $parts = explode(' ', trim($name));
                    $found[] = trim($parts[0], "`");
                }
            }
        }
        return array_values(array_unique($found));
    }
}
