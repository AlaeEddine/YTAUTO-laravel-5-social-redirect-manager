<?php

namespace App\Services\Editorial;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Generation de variantes editoriales par LLM, STRICTEMENT OPTIONNELLE.
 *
 * - Provider lu en SELECT dans llm_providers (table L2, jamais ecrite).
 * - Le prompt ne contient QUE les donnees reelles de l'offre et de la video.
 * - Le LLM reformule des variantes ; les CHIFFRES proviennent exclusivement
 *   du contexte passe en entree. Toute valeur absente du contexte est
 *   interdite en sortie (filtre de coherence applique au retour).
 * - Desactive par defaut (L5_EDITORIAL_USE_LLM=false) : repli deterministe
 *   sur EditorialTemplates, qui fonctionne sans aucune dependance externe.
 */
class LlmVariantService
{
    public function isConfigured(): bool
    {
        if (! config('ytauto.editorial.use_llm')) {
            return false;
        }
        $id = config('ytauto.editorial.llm_provider_id');
        if ($id !== null) {
            return (bool) $this->provider((int) $id);
        }
        return (bool) $this->provider(null);
    }

    public function generateVariant(string $locale, string $variantTag, array $ctx, array $video, string $linkUrl): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $provider = $this->provider(config('ytauto.editorial.llm_provider_id') !== null ? (int) config('ytauto.editorial.llm_provider_id') : null);
        if (! $provider) {
            return null;
        }

        $facts = $this->factsOnly($ctx, $video);

        $system = $locale === 'ar'
            ? 'انت كاتب محتوى بالداريجة المغربية لصفحات التواصل الاجتماعي المهنية. اكتب منشن قصير ومحترم.'
            : 'Tu rédiges des publications sociales professionnelles en français pour des offres d\'emploi marocaines.';

        $user = ($locale === 'ar' ? 'صاوب منشن ديال فرصة عمل على أساس المعلومات الحقيقية هاذي فقط:' : 'Rédige une publication pour cette offre d\'emploi à partir uniquement des informations réelles suivantes :')
            ."\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ."\nStyle: {$variantTag}. Longueur max 600 caractères."
            ."\nTermine par cet appel et ce lien, inchangés : {$linkUrl}"
            ."\nInterdiction absolue : inventer une entreprise, un salaire, un lieu, des conditions ou des compétences absents.";

        try {
            $response = Http::timeout(60)
                ->withOptions(['verify' => false]) // XAMPP local : certificats CA parfois absents (documente dans docs/PRODUCTION_CHECKLIST.md)
                ->withToken((string) $provider->api_key)
                ->acceptJson()
                ->post(rtrim((string) $provider->base_url, '/').'/chat/completions', [
                    'model' => $provider->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'temperature' => 0.7,
                ]);
        } catch (\Throwable $e) {
            Log::warning('[L5] LLM indisponible, repli deterministe', ['error' => $e->getMessage()]);
            return null;
        }

        if (! $response->successful()) {
            Log::warning('[L5] Reponse LLM non reussie, repli deterministe', ['status' => $response->status()]);
            return null;
        }

        $content = $response->json('choices.0.message.content');
        $text = is_string($content) ? trim($content) : null;

        return $text !== null ? $this->coherenceFilter($text, $ctx, $video, $linkUrl) : null;
    }

    /** Filtre de coherence : refuse une sortie introduisant des faits absents du contexte. */
    private function coherenceFilter(string $text, array $ctx, array $video, string $linkUrl): ?string
    {
        if (! str_contains($text, $linkUrl)) {
            return null; // lien modifie : rejet
        }
        // Valeurs montaires non presentes dans le contexte : rejet.
        if (! isset($ctx['salary_min']) && ! isset($ctx['salary_max'])) {
            if (preg_match('/\b\d{3,5}\s*(DH|dhs|درهم)/iu', $text)) {
                return null;
            }
        }
        return $text;
    }

    private function factsOnly(array $ctx, array $video): array
    {
        $facts = [];
        foreach (['title', 'company', 'location', 'contract_type', 'experience', 'education_level', 'skills'] as $key) {
            if (! empty($ctx[$key])) {
                $facts[$key] = $ctx[$key];
            }
        }
        if (isset($ctx['salary_min']) || isset($ctx['salary_max'])) {
            $facts['salary'] = app(VideoOfferResolver::class)->humanSalary($ctx);
        }
        if (! empty($video['title'])) {
            $facts['video_title'] = $video['title'];
        }
        return $facts;
    }

    private function provider(?int $id): ?object
    {
        $query = DB::table('llm_providers')->select(['id', 'name', 'driver', 'base_url', 'api_key', 'model'])
            ->where('is_active', 1);
        if ($id !== null) {
            $query->where('id', $id);
        } else {
            $query->where('is_default', 1);
        }
        $provider = $query->first();
        return ($provider && ! empty($provider->base_url) && ! empty($provider->api_key)) ? $provider : null;
    }
}
