<?php

return [

    'default' => env('QUEUE_CONNECTION', 'l5-database'),

    'connections' => [

        // Queue DB dediee L5 : tables l5_jobs / l5_failed_jobs / l5_job_batches.
        // Aucune utilisation des tables queues L1 (jobs), L2, L3 ou L4.
        'l5-database' => [
            'driver' => 'database',
            'connection' => env('DB_CONNECTION', 'mysql'),
            'table' => 'l5_jobs',
            'queue' => 'l5-default',
            'retry_after' => 120,
            'after_commit' => false,
        ],

        'sync' => [
            'driver' => 'sync',
        ],
    ],

    'batching' => [
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'l5_job_batches',
    ],

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'l5_failed_jobs',
    ],

];
