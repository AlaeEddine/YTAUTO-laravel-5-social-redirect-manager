<?php

namespace App\Services\Publication;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * L4PublicationReader : couche d'abstraction UNIQUE de lecture des
 * publications YouTube realisees par L4 (master prompt §6.4).
 *
 * - SELECT uniquement (aucune ecriture L4, jamais).
 * - Tables/colonnes configurables via config/ytauto.php.
 * - Aucune dependance au planning L4 : on interroge l'ETAT de publication
 *   (statuts "publie" + identifiants YouTube reels), pas le calendrier.
 * - Incompatibilite de schema => exception explicite, jamais d'erreur
 *   silencieuse.
 */
class L4PublicationReader
{
    /** Liste les chaines actives L4 (code fr/ar issu de la donnee metier). */
    public function activeChannels(): array
    {
        $this->assertSchema();
        $rows = DB::table($this->table('channels_table'))
            ->select(['id', 'code', 'label', 'default_language', 'is_active'])
            ->where('is_active', 1)
            ->orderBy('code')
            ->get()
            ->toArray();

        return $rows;
    }

    /**
     * Uploads reellement publies apres un curseur d'id (polling incrementiel).
     * Ne presuppose NI horaires, NI volume, NI ordre FR/AR.
     */
    public function publishedUploadsSince(?int $afterUploadId, int $limit = 50): array
    {
        $this->assertSchema();

        $query = DB::table($this->table('uploads_table'))
            ->select([
                'id', 'channel_id', 'narration_job_id', 'language', 'title',
                'privacy', 'status', 'youtube_video_id', 'youtube_url',
                'published_at', 'thumbnail_path_l3', 'created_at',
            ])
            ->whereIn('status', $this->publishedStatuses())
            ->whereIn('privacy', $this->validPrivacies())
            ->orderBy('id');

        if ($afterUploadId !== null && $afterUploadId > 0) {
            $query->where('id', '>', $afterUploadId);
        }

        return $query->limit($limit)->get()->toArray();
    }

    /**
     * Uploads "publies" sans youtube_url resolue : candidats a la resolution
     * (etat d'attente, jamais de publication sans destination confirmee).
     */
    public function uploadsAwaitingUrl(int $limit = 50): array
    {
        $this->assertSchema();

        return DB::table($this->table('uploads_table'))
            ->select(['id', 'channel_id', 'youtube_video_id', 'youtube_url', 'updated_at'])
            ->whereIn('status', $this->publishedStatuses())
            ->whereNull('youtube_url')
            ->whereNotNull('youtube_video_id')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    /** Reconciliation : derniers uploads publies toutes langues (catch-up). */
    public function recentPublishedUploads(int $limit = 200): array
    {
        $this->assertSchema();

        return DB::table($this->table('uploads_table'))
            ->select(['id', 'channel_id', 'language', 'status', 'youtube_video_id', 'youtube_url', 'published_at'])
            ->whereIn('status', $this->publishedStatuses())
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    public function uploadById(int $uploadId): ?object
    {
        $this->assertSchema();

        return DB::table($this->table('uploads_table'))
            ->select([
                'id', 'channel_id', 'narration_job_id', 'language', 'title',
                'privacy', 'status', 'youtube_video_id', 'youtube_url',
                'published_at', 'thumbnail_path_l3', 'source_ref', 'tags',
            ])
            ->where('id', $uploadId)
            ->first();
    }

    /** Evenements d'upload L4 : resolution VERIFIEE d'URL (jamais fabriquee). */
    public function uploadEvents(int $uploadId, ?string $action = null): array
    {
        $this->assertSchema();

        $query = DB::table($this->table('upload_events_table'))
            ->select(['id', 'upload_id', 'action', 'attempt', 'http_status', 'error_code', 'error_message', 'created_at'])
            ->where('upload_id', $uploadId)
            ->orderByDesc('id');

        if ($action !== null) {
            $query->where('action', $action);
        }

        return $query->limit(50)->get()->toArray();
    }

    public function channelById(int $channelId): ?object
    {
        $this->assertSchema();

        return DB::table($this->table('channels_table'))
            ->select(['id', 'code', 'label', 'default_language', 'is_active'])
            ->where('id', $channelId)
            ->first();
    }

    // ------------------------------------------------------------------
    // Helpers internes
    // ------------------------------------------------------------------

    private function table(string $key): string
    {
        return (string) config('ytauto.l4.'.$key);
    }

    private function publishedStatuses(): array
    {
        return (array) config('ytauto.l4.published_statuses', ['published']);
    }

    private function validPrivacies(): array
    {
        return (array) config('ytauto.l4.valid_privacy', ['public']);
    }

    /**
     * Verifie que le contrat de schema attendu existe dans la base partagee.
     * En cas d'evolution de L4 : erreur EXPLICITE (compatibilite a corriger
     * dans config/ytauto.php), jamais de comportement silencieux.
     */
    public function assertSchema(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }

        $problems = [];

        foreach ([
            'uploads_table' => config('ytauto.l4.expected_upload_columns'),
            'channels_table' => config('ytauto.l4.expected_channel_columns'),
        ] as $key => $expectedColumns) {
            $tableName = (string) config('ytauto.l4.'.$key);
            if (! Schema::hasTable($tableName)) {
                $problems[] = "Table {$tableName} absente (cle de config ytauto.l4.{$key}).";
                continue;
            }
            foreach ($expectedColumns as $column) {
                if (! Schema::hasColumn($tableName, $column)) {
                    $problems[] = "Colonne {$tableName}.{$column} absente : le schema L4 a evolue.";
                }
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                "[L5] Incompatibilite de contrat avec le schema L4 : ".implode(' | ', $problems).
                ' -> Adapter config/ytauto.php (section l4) avant de continuer.'
            );
        }

        $checked = true;
    }
}
