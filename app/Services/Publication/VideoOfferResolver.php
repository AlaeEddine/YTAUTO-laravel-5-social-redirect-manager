<?php

namespace App\Services\Publication;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resolution du CONTEXTE EDITORIAL d'une video (l'offre d'emploi reelle),
 * a partir des couches L1/L2/L3 en lecture seule. Aucune invention : si une
 * donnee ne peut pas etre resolue, elle reste ABSENTE du contenu genere.
 *
 * Chemins tentes (tous SELECT) :
 *  A. l4_uploads.narration_job_id -> narration_jobs -> pipeline_runs
 *     (via source_ref / source_fingerprint) -> snapshot / job_offers.
 *  B. l4_daily_selections (selection_date = date de publication, channel_code)
 *     -> offer_id -> job_offers.
 *  C. pipeline_runs.source_snapshot (snapshot JSON de l'offre conserve par L2).
 */
class VideoOfferResolver
{
    /**
     * @return array{found: bool, context: array, paths: string[]}
     *         $context ne contient QUE des champs reellement resolus.
     */
    public function resolve(object $upload, ?object $channel): array
    {
        $paths = [];
        $context = [];

        $channelCode = strtolower((string) ($channel->code ?? ''));

        // --- Chemin A : narration_jobs -> pipeline_runs -------------------
        if (! empty($upload->narration_job_id) && Schema::hasTable('narration_jobs')) {
            $paths[] = 'A:narration_jobs';
            $narration = DB::table('narration_jobs')
                ->select(['id', 'source_ref', 'title', 'language', 'voice', 'avatar', 'youtube_title'])
                ->where('id', (int) $upload->narration_job_id)
                ->first();

            if ($narration && ! empty($narration->source_ref) && Schema::hasTable('pipeline_runs')) {
                $paths[] = 'A2:pipeline_runs';
                $run = $this->findPipelineRun($narration->source_ref);
                if ($run) {
                    $context = $this->contextFromPipelineRun($run, $context);
                }
            }
            if ($narration) {
                $context['narration_title'] = $narration->title;
            }
        }

        // --- Chemin B : selections journalieres L4 -> offre L1 ------------
        if ($context === [] && Schema::hasTable('l4_daily_selections')) {
            $paths[] = 'B:l4_daily_selections';
            $selectionDate = $upload->published_at
                ? substr((string) $upload->published_at, 0, 10)
                : null;

            if ($selectionDate && $channelCode !== '') {
                $selection = DB::table('l4_daily_selections')
                    ->select(['offer_id', 'offer_table', 'channel_code', 'selection_date'])
                    ->where('selection_date', $selectionDate)
                    ->where('channel_code', $channelCode)
                    ->where('status', 'consumed')
                    ->orderByDesc('slot')
                    ->first();

                if ($selection && Schema::hasTable('job_offers')) {
                    $context = $this->contextFromOfferId((int) $selection->offer_id, (string) ($selection->offer_table ?? 'job_offers_published'));
                }
            }
        }

        return [
            'found' => $context !== [],
            'context' => $context,
            'paths' => $paths,
        ];
    }

    private function findPipelineRun(string $sourceRef): ?object
    {
        // L2 encode la reference source dans pipeline_runs.source_id
        // (varchar) + source_table. On tente l'appariement direct, puis la
        // recherche par empreinte si le format est different.
        $direct = DB::table('pipeline_runs')
            ->select(['id', 'source_id', 'source_table', 'source_fingerprint', 'source_snapshot', 'variant', 'category'])
            ->where('source_id', $sourceRef)
            ->orderByDesc('id')
            ->first();

        if ($direct) {
            return $direct;
        }

        // source_ref peut contenir l'id du run (ex: "pipeline_runs:12").
        if (preg_match('/(\d+)\s*$/', $sourceRef, $m)) {
            $byId = DB::table('pipeline_runs')
                ->select(['id', 'source_id', 'source_table', 'source_fingerprint', 'source_snapshot', 'variant', 'category'])
                ->where('id', (int) $m[1])
                ->first();
            if ($byId) {
                return $byId;
            }
        }

        return null;
    }

    private function contextFromPipelineRun(object $run, array $context): array
    {
        // Le snapshot source contient l'offre telle que vue par L2.
        $snapshot = json_decode((string) ($run->source_snapshot ?? 'null'), true);
        if (is_array($snapshot)) {
            $context = $this->mergeOfferFields($context, $snapshot);
        }

        // Complement : lecture directe de l'offre L1 si l'id est exploitable.
        $sourceId = $run->source_id ?? null;
        if ($sourceId !== null && Schema::hasTable('job_offers')) {
            $table = in_array($run->source_table ?? '', ['job_offers', 'job_offers_published'], true)
                ? 'job_offers'
                : null;
            if ($table !== null) {
                $context = $this->contextFromOfferId((int) $sourceId, $table) + $context;
            }
        }

        $context['pipeline_category'] = $run->category ?? null;
        $context['pipeline_variant'] = $run->variant ?? null;

        return $context;
    }

    /** Champ par champ : ne recopie que ce qui existe reellement. */
    private function contextFromOfferId(int $offerId, string $offerTable): array
    {
        $table = $offerTable === 'job_offers_published' ? 'job_offers' : $offerTable;
        if (! Schema::hasTable($table)) {
            return [];
        }

        $offer = DB::table($table)
            ->select([
                'title', 'company', 'location', 'contract_type', 'experience',
                'education_level', 'skills', 'salary_min', 'salary_max',
                'salary_currency', 'salary_periodicity', 'description',
                'original_url', 'published_at', 'application_deadline',
            ])
            ->where('id', $offerId)
            ->first();

        return $offer ? $this->mergeOfferFields([], (array) $offer) : [];
    }

    private function mergeOfferFields(array $context, array $fields): array
    {
        $known = [
            'title', 'company', 'location', 'contract_type', 'experience',
            'education_level', 'skills', 'salary_min', 'salary_max',
            'salary_currency', 'salary_periodicity', 'description',
            'original_url', 'published_at', 'application_deadline',
        ];
        foreach ($known as $key) {
            $value = $fields[$key] ?? null;
            if ($value !== null && ($context[$key] ?? null) === null) {
                $context[$key] = is_string($value) && mb_strlen($value) > 600
                    ? mb_substr($value, 0, 600)
                    : $value;
            }
        }
        return $context;
    }

    /** Salaire humain SI ET SEULEMENT SI les donnees existent (jamais invente). */
    public function humanSalary(?array $context): ?string
    {
        $min = $context['salary_min'] ?? null;
        $max = $context['salary_max'] ?? null;
        if ($min === null && $max === null) {
            return null;
        }

        $currency = $context['salary_currency'] ?? 'DH';
        $periodicity = $context['salary_periodicity'] ?? '';

        $fmt = fn ($v) => number_format((float) $v, 0, ',', ' ');
        $text = match (true) {
            $min !== null && $max !== null && (float) $min !== (float) $max => $fmt($min).' - '.$fmt($max).' '.$currency,
            $min !== null => $fmt($min).' '.$currency,
            default => $fmt($max).' '.$currency,
        };

        return match ($periodicity) {
            'mensuel' => $text.' par mois',
            'annuel' => $text.' par an',
            default => $text,
        };
    }
}
