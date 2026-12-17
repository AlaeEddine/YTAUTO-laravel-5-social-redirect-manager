<?php

/**
 * YTautomation L5 - configuration du contrat L4 et des comportements L5.
 *
 * REGLE (master prompt §6.4) : L5 ne codifie NI les heures, NI le nombre de
 * videos, NI la frequence de L4. Elle decouvre les videos via le contrat
 * ci-dessous, entierement configurable. Si L4 change son planning, son
 * processus ou son schema, on adapte cette configuration sans reecrire le
 * coeur de L5 ; en cas d'incompatibilite de schema, une erreur explicite est
 * levee (jamais d'erreur silencieuse).
 */

return [

    /*
    |----------------------------------------------------------------------
    | Contrat de lecture L4 (SELECT uniquement, jamais d'ecriture L4)
    |----------------------------------------------------------------------
    */

    'l4' => [

        'uploads_table' => env('L5_L4_UPLOADS_TABLE', 'l4_uploads'),
        'channels_table' => env('L5_L4_CHANNELS_TABLE', 'l4_channels'),
        'upload_events_table' => env('L5_L4_UPLOAD_EVENTS_TABLE', 'l4_upload_events'),
        'narration_jobs_table' => env('L5_L4_NARRATION_JOBS_TABLE', 'narration_jobs'),
        'pipeline_runs_table' => env('L5_L4_PIPELINE_RUNS_TABLE', 'pipeline_runs'),
        'job_offers_table' => env('L5_L4_JOB_OFFERS_TABLE', 'job_offers'),
        'daily_selections_table' => env('L5_L4_DAILY_SELECTIONS_TABLE', 'l4_daily_selections'),

        // Statuts d'upload consideres comme "reellement publies" (configurable).
        'published_statuses' => array_values(array_filter(explode(',', env('L5_L4_PUBLISHED_STATUSES', 'published')))),

        // Privacies acceptees comme destination de redirection.
        'valid_privacies' => array_values(array_filter(explode(',', env('L5_L4_VALID_PRIVACIES', 'public')))),

        // Colonnes attendues : si une colonne manque, l5:doctor produit une
        // erreur de compatibilite EXPLICITE (pas d'echec silencieux).
        'expected_upload_columns' => [
            'id', 'channel_id', 'narration_job_id', 'language', 'title',
            'privacy', 'status', 'youtube_video_id', 'youtube_url',
            'published_at', 'thumbnail_path_l3', 'created_at',
        ],
        'expected_channel_columns' => ['id', 'code', 'label', 'is_active'],

        // Langues des chaines (business : FR + AR, mais rien n'est code en dur
        // dans le coeur : la liste sert au filtrage editorial FR/AR).
        'channel_language_map' => ['fr' => 'fr', 'ar' => 'ar'],

        // Resolution d'URL : tentatives max si youtube_video_id existe mais
        // youtube_url est NULL (resolution VERIFIEE via l4_upload_events).
        'resolve_url_max_attempts' => (int) env('L5_L4_RESOLVE_URL_MAX_ATTEMPTS', 5),
    ],

    /*
    |----------------------------------------------------------------------
    | Decouverte autonome (polling, cursor, catch-up, reconciliation)
    |----------------------------------------------------------------------
    */

    'discovery' => [
        'interval_minutes' => (int) env('L5_DISCOVERY_INTERVAL_MINUTES', 5),
        'batch' => (int) env('L5_DISCOVERY_BATCH', 50),
        // Reconciliation complete au moins toutes les N heures (catch-up).
        'reconcile_every_hours' => 6,
    ],

    /*
    |----------------------------------------------------------------------
    | Publication : pacer propre a L5 (aucune dependance au planning L4)
    |----------------------------------------------------------------------
    */

    'publish' => [
        'min_interval_minutes' => (int) env('L5_PUBLISH_MIN_INTERVAL_MINUTES', 45),
        'daily_cap_per_account' => (int) env('L5_PUBLISH_DAILY_CAP_PER_ACCOUNT', 12),
        'max_attempts' => (int) env('L5_PUBLISH_MAX_ATTEMPTS', 5),
        // Delai avant publication quand une reponse API a ete perdue (cas
        // "publication possiblement creee mais non confirmee") : verification
        // avant tout nouvel essai (jamais de renvoi aveugle).
        'unconfirmed_hold_minutes' => 30,
    ],

    /*
    |----------------------------------------------------------------------
    | Editorial : variantes, LLM optionnel, garde anti-invention
    |----------------------------------------------------------------------
    */

    'editorial' => [
        'variant_tags' => array_values(array_filter(explode(',', env('L5_EDITORIAL_VARIANT_TAGS', 'direct,question,salaire')))),
        'use_llm' => (bool) env('L5_EDITORIAL_USE_LLM', false),
        'llm_provider_id' => env('L5_EDITORIAL_LLM_PROVIDER_ID'),
        'max_hashtags_fr' => 4,
        'max_hashtags_ar' => 4,
    ],

    /*
    |----------------------------------------------------------------------
    | Connecteurs sociaux (identifiants + scopes par plateforme)
    | Les scopes demandes ne declarent que ce que l'audit documentaire a
    | valide (voir docs/API_CAPABILITY_MATRIX.md).
    |----------------------------------------------------------------------
    */

    'connectors' => [

        'facebook' => [
            'enabled' => (bool) env('L5_FACEBOOK_ENABLED', true),
            // Accepte le nom canonique (APP_ID) et l'alias deja present dans
            // certains .env (CLIENT_ID) : aucun identifiant n'est invente.
            'app_id' => env('L5_FACEBOOK_APP_ID') ?: env('L5_FACEBOOK_CLIENT_ID'),
            'app_secret' => env('L5_FACEBOOK_APP_SECRET') ?: env('L5_FACEBOOK_CLIENT_SECRET'),
            'graph_version' => env('L5_FACEBOOK_GRAPH_VERSION', 'v27.0'),
            'scopes' => array_values(array_filter(explode(',', env('L5_FACEBOOK_SCOPES', 'pages_show_list,pages_manage_posts,pages_read_engagement')))),
        ],

        'instagram' => [
            'enabled' => (bool) env('L5_INSTAGRAM_ENABLED', true),
            'app_id' => env('L5_INSTAGRAM_APP_ID') ?: env('L5_INSTAGRAM_CLIENT_ID'),
            'app_secret' => env('L5_INSTAGRAM_APP_SECRET') ?: env('L5_INSTAGRAM_CLIENT_SECRET'),
            'scopes' => array_values(array_filter(explode(',', env('L5_INSTAGRAM_SCOPES', 'instagram_business_basic,instagram_business_content_publish')))),
        ],

        'tiktok' => [
            'enabled' => (bool) env('L5_TIKTOK_ENABLED', true),
            'client_key' => env('L5_TIKTOK_CLIENT_KEY') ?: env('L5_TIKTOK_CLIENT_ID'),
            'client_secret' => env('L5_TIKTOK_CLIENT_SECRET'),
            'scopes' => array_values(array_filter(explode(',', env('L5_TIKTOK_SCOPES', 'user.info.basic,video.publish')))),
        ],

        'linkedin' => [
            'enabled' => (bool) env('L5_LINKEDIN_ENABLED', true),
            'client_id' => env('L5_LINKEDIN_CLIENT_ID'),
            'client_secret' => env('L5_LINKEDIN_CLIENT_SECRET'),
            'scopes' => array_values(array_filter(explode(',', env('L5_LINKEDIN_SCOPES', 'r_organization_social,w_organization_social')))),
            'api_version' => env('L5_LINKEDIN_API_VERSION', '202609'),
        ],
    ],

    /*
    |----------------------------------------------------------------------
    | Tracking public (domaine different de .local)
    |----------------------------------------------------------------------
    */

    'tracking' => [
        'public_base_url' => rtrim(env('L5_PUBLIC_BASE_URL', ''), '/'),
        'token_length' => (int) env('L5_TRACKING_TOKEN_LENGTH', 14),
        'clicks_per_ip_per_minute' => (int) env('L5_TRACKING_CLICKS_PER_IP_PER_MIN', 20),
        'dedup_window_hours' => (int) env('L5_TRACKING_DEDUP_WINDOW_HOURS', 24),
        // Robots / agents obvious : clic ignore (pas de donnee enregistree).
        'bot_user_agent_patterns' => ['bot', 'crawler', 'spider', 'facebookexternalhit', 'preview', 'slack', 'whatsapp', 'twitterbot'],
    ],

    'l6_attribution' => [
        'base_url' => rtrim((string) env('L6_ATTRIBUTION_BASE_URL', ''), '/'),
        'ingest_path' => (string) env('L6_ATTRIBUTION_INGEST_PATH', '/api/v1/attribution/l5/ingest'),
        'secret' => (string) env('L6_ATTRIBUTION_INGEST_SECRET', ''),
        'timeout_seconds' => max(2, min(30, (int) env('L6_ATTRIBUTION_TIMEOUT_SECONDS', 10))),
    ],

    /*
    |----------------------------------------------------------------------
    | Garde d'ecriture DB (securite de la base partagee)
    | block | log | off
    |----------------------------------------------------------------------
    */

    'write_guard' => env('L5_WRITE_GUARD', 'block'),

    /*
    |----------------------------------------------------------------------
    | Prefixe de tables L5 (utilise par la verification statique des
    | migrations et par la garde d'ecriture).
    |----------------------------------------------------------------------
    */

    'table_prefix' => 'l5_',
];
