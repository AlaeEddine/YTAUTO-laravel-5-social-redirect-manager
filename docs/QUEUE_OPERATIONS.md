# QUEUE_OPERATIONS — L5

## 1. Isolation

| Élément | Valeur |
|---|---|
| Connexion | `l5-database` (config/queue.php) |
| Table jobs | `l5_jobs` — jamais `jobs` (L1), `l2_jobs`, `l3_jobs`, `l4_jobs` |
| Failed | `l5_failed_jobs` |
| Batches | `l5_job_batches` |
| Queue par défaut | `l5-default` |

## 2. Jobs et leur stratégie de retry

| Job | tries | backoff | Nature |
|---|---|---|---|
| `DiscoverPublishedVideos` | 3 | 60 s | rejouable (idempotent par curseur + verrou) |
| `ResolveVideoUrl` | 5 | 300 s | rejouable (états `awaiting_url` bornés à 5 essais) |
| `GeneratePostContent` | 3 | 120 s | idempotent (clé unique campagne/compte/variante) |
| `PublishSocialPost` | **1** | — | bornage INTERNE : jamais de renvoi aveugle ; `unconfirmed` → vérification d'abord |
| `RefreshSocialTokens` | 2 | — | sécurité : échec → compte `expired` (pas de boucle) |
| `SyncPlatformMetrics` | 3 | — | rejouable (upsert unique post/jour) |
| `ReconcileCampaigns` | 2 | — | idempotent (catch-up, verrou 5 min) |

## 3. Worker Windows (supervision)

`deploy\workers\l5-worker.ps1` :

- boucle `php artisan queue:work l5-database --queue=l5-default --tries=3 --timeout=300 --max-time=3600` ;
- relance automatique (code ≠ 0 → backoff 15 s) ;
- **verrou fichier** `storage\framework\l5-worker.lock` (2 min) : aucun double worker ;
- fichiers de signal : `l5-worker.stop` (arrêt propre), `l5-worker-restart` (relance propre) ;
- journaux : `storage\logs\l5-worker*.log`.

## 4. Opérations usuelles

```bat
:: etat des jobs en attente
php artisan tinker --execute="print_r(DB::table('l5_jobs')->select('queue',DB::raw('count(*) n'))->groupBy('queue')->get());"

:: jobs echoues
php artisan queue:failed            -- table l5_failed_jobs
php artisan queue:retry <uuid>
php artisan queue:forget <uuid>

:: reprise apres crash
php artisan queue:restart           -- les workers actifs finissent le job puis se relancent

:: purge des jobs bloques (reserved_at > timeout)
:: 1) verifier, 2) re-liberer avec :
php artisan queue:retry all
```

## 5. Publications vs jobs

Les **publications** ne sont pas des jobs rejetés/rejoués brutalement :
`PublishingService` gère ses propres bornages + statut `unconfirmed`
(réponse API perdue → vérification avant nouvel essai). Voir
`API_INTEGRATION_DECISIONS.md` (D1-D4) et `RECOVERY_PROCEDURES.md`.
