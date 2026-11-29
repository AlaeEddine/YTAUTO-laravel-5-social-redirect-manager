<?php

namespace App\Services\Editorial;

/**
 * Modeles editoriaux deterministes FR / AR (darija marocaine pour AR).
 * REGLES (master prompt §6.9) :
 *  - FR et AR : contenus ADAPTES, pas des traductions mecaniques.
 *  - Aucune donnee inventee : chaque champ insere existe dans le contexte
 *    (offre L1 resolue ou metadonnees reelles L4). Les placeholders qui
 *    ne correspondent a aucune donnee sont omis, pas remplis par du fluff.
 */
class EditorialTemplates
{
    /**
     * @param array $ctx  contexte editorial reel (offre L1 + metadonnees video)
     * @param array $video metadonnees video (titre, langue, url)
     * @return array{hook: string, body: string[], cta: string, hashtags: string[]}
     */
    public function build(string $locale, string $variantTag, array $ctx, array $video): array
    {
        return $locale === 'ar'
            ? $this->buildArabic($variantTag, $ctx, $video)
            : $this->buildFrench($variantTag, $ctx, $video);
    }

    // ------------------------------------------------------------- FR ----

    private function buildFrench(string $variantTag, array $ctx, array $video): array
    {
        $job = trim((string) ($ctx['title'] ?? $video['title'] ?? ''));
        $company = trim((string) ($ctx['company'] ?? ''));
        $location = trim((string) ($ctx['location'] ?? ''));
        $contract = trim((string) ($ctx['contract_type'] ?? ''));
        $experience = trim((string) ($ctx['experience'] ?? ''));
        $salary = $ctx['human_salary'] ?? null;

        // Hook selon la variante (toujours base sur des donnees reelles).
        $hook = match ($variantTag) {
            'question' => $job !== ''
                ? "Vous cherchez un poste : {$job} ?"
                : 'Vous cherchez une nouvelle opportunité professionnelle ?',
            'salaire' => ($salary !== null && $job !== '')
                ? "Salaire : {$salary} pour le poste : {$job}."
                : ($job !== '' ? "Le poste du jour : {$job}." : 'Une nouvelle opportunité vient d\'être publiée.'),
            default => $job !== ''
                ? "Offre d'emploi : {$job}."
                : 'Nouvelle offre d\'emploi marocaine.',
        };

        // Corps : uniquement des faits reellement disponibles.
        $body = [];
        if ($company !== '') {
            $body[] = "Entreprise : {$company}";
        }
        if ($location !== '') {
            $body[] = "Lieu : {$location}";
        }
        if ($contract !== '') {
            $body[] = "Contrat : {$contract}";
        }
        if ($experience !== '') {
            $body[] = "Expérience : {$experience}";
        }
        if ($salary !== null) {
            $body[] = "Salaire : {$salary}";
        }
        $body[] = 'Compétences recherchées, conditions et mode de candidature sont présentés dans notre vidéo.';

        $cta = 'Regardez la présentation complète de cette offre dans notre dernière vidéo :';

        $hashtags = $this->frenchHashtags($ctx, $video);

        return ['hook' => $hook, 'body' => $body, 'cta' => $cta, 'hashtags' => $hashtags];
    }

    // ------------------------------------------------------------- AR ----

    private function buildArabic(string $variantTag, array $ctx, array $video): array
    {
        $job = trim((string) ($ctx['title'] ?? $video['title'] ?? ''));
        $company = trim((string) ($ctx['company'] ?? ''));
        $location = trim((string) ($ctx['location'] ?? ''));
        $contract = trim((string) ($ctx['contract_type'] ?? ''));
        $salary = $ctx['human_salary'] ?? null;

        $hook = match ($variantTag) {
            'question' => $job !== ''
                ? "واش كتقلب على وظيفة {$job}؟"
                : 'واش كتقلب على خدمة جديدة فالمغرب؟',
            'salaire' => ($salary !== null && $job !== '')
                ? "الراتب: {$salary} في وظيفة {$job}."
                : ($job !== '' ? "وظيفة اليوم: {$job}." : 'فرصة عمل جديدة فالمغرب.'),
            default => $job !== ''
                ? "فرصة عمل: {$job}."
                : 'فرصة عمل جديدة فالمغرب.',
        };

        $body = [];
        if ($company !== '') {
            $body[] = "الشركة: {$company}";
        }
        if ($location !== '') {
            $body[] = "المدينة: {$location}";
        }
        if ($contract !== '') {
            $body[] = "نوع العقد: {$contract}";
        }
        if ($salary !== null) {
            $body[] = "الراتب: {$salary}";
        }
        $body[] = 'المهارات المطلوبة وشروط التقديم مقدمين فالفيديو الجديد ديالنا.';

        $cta = 'شاهد العرض الكامل ديال هاد الوظيفة فالفيديو الجديد ديالنا:';

        $hashtags = $this->arabicHashtags($ctx, $video);

        return ['hook' => $hook, 'body' => $body, 'cta' => $cta, 'hashtags' => $hashtags];
    }

    // -------------------------------------------------- Hashtags reels ----

    private function frenchHashtags(array $ctx, array $video): array
    {
        $tags = ['#EmploiMaroc', '#Recrutement'];

        $job = trim((string) ($ctx['title'] ?? $video['title'] ?? ''));
        if ($job !== '' && preg_match('/[\pL\pN]+/u', $job, $m)) {
            $tags[] = '#'.mb_substr($m[0], 0, 24);
        }
        $location = trim((string) ($ctx['location'] ?? ''));
        if ($location !== '' && preg_match('/[\pL\pN]+/u', $location, $m)) {
            $tags[] = '#'.mb_substr($m[0], 0, 24);
        }

        return array_slice(array_values(array_unique($tags)), 0, (int) config('ytauto.editorial.max_hashtags_fr', 4));
    }

    private function arabicHashtags(array $ctx, array $video): array
    {
        $tags = ['#وظائف_المغرب', '#وظائف'];

        $job = trim((string) ($ctx['title'] ?? $video['title'] ?? ''));
        if ($job !== '' && preg_match('/[\p{Arabic}\pN]+/u', $job, $m)) {
            $tags[] = '#'.mb_substr($m[0], 0, 24);
        }
        $location = trim((string) ($ctx['location'] ?? ''));
        if ($location !== '' && preg_match('/[\p{Arabic}\pN]+/u', $location, $m)) {
            $tags[] = '#'.mb_substr($m[0], 0, 24);
        }

        return array_slice(array_values(array_unique($tags)), 0, (int) config('ytauto.editorial.max_hashtags_ar', 4));
    }
}
