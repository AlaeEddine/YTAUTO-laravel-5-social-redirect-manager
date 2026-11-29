# DATABASE_SCHEMA — L5 (base MySQL partagée `joboffers`)

> **Règle absolue** : la base `joboffers` (MariaDB 10.6 / utf8mb4_unicode_ci)
> est UNIQUE et PARTAGÉE avec L1-L4. Aucune autre base, aucun schéma parallèle,
> aucune duplication de données. L5 n'écrit **que** dans ses tables `l5_*`.

## 1. Tables L5 créées (toutes préfixées `l5_`)

| Table | Rôle | Points notables |
|---|---|---|
| `l5_migrations` | repository de migrations isolé | config/database.php `migrations.table` |
| `l5_jobs` / `l5_failed_jobs` / `l5_job_batches` | queue DB dédiée | connexion `l5-database` ; jamais les tables `jobs` L1 |
| `l5_users` / `l5_password_reset_tokens` | authentification locale | compte propre L5 (`l5:admin:user`) |
| `l5_videos` | registre des vidéos détectées | `upload_id` UNIQUE (référence logique L4, sans FK) ; cache léger + état de résolution |
| `l5_campaigns` | une campagne par vidéo | `upload_id` UNIQUE → idempotence ; contexte éditorial JSON (données réelles uniquement) |
| `l5_social_accounts` | comptes OAuth | tokens **chiffrés** ; capacités vérifiées JSON ; uniques (platform, external_id) |
| `l5_social_posts` | posts | UNIQUE (campaign_id, account_id, variant_tag) + `idempotency_key` UNIQUE ; statut `unconfirmed` |
| `l5_post_events` | journal publication | requête/réponse expurgées |
| `l5_tracking_links` | tokens publics | destination stockée (YouTube uniquement) ; expiration |
| `l5_tracking_clicks` | clics | `dedup_key` UNIQUE (lien+ip+jour) ; ip_hash 24 car. (SHA-256 tronqué) |
| `l5_landing_views` | vues landing (bio) | attribution profil, jamais post |
| `l5_publication_slots` | calendrier interne L5 | découplé du planning L4 |
| `l5_platform_metrics` | métriques documentées | UNIQUE (post_id, captured_on) ; null si non disponible |
| `l5_state` | curseurs/verrous | polling id incrémentiel |
| `l5_settings` | paramètres édables | JSON |
| `l5_api_events` | journal OAuth/connecteurs | expurgé |

## 2. Tables L1-L4 LUES (SELECT uniquement)

| Table | Usage L5 |
|---|---|
| `l4_uploads` | découverte (statut, youtube_video_id/url, langue, miniature, narration_job_id) |
| `l4_channels` | chaîne FR/AR (code), langue métier fiable |
| `l4_upload_events` | résolution vérifiée d'URL |
| `l4_daily_selections` | chemin B de résolution d'offre |
| `narration_jobs` (L3) | source_ref → pipeline_runs |
| `pipeline_runs` / `generated_scripts` (L2) | contexte éditorial, snapshot d'offre |
| `job_offers` / vue `job_offers_published` (L1) | données de l'offre |
| `llm_providers` (L2) | LLM optionnel (SELECT) |

**Jamais de FK vers ces tables** (référence logique) — aucune écriture (garde
d'écriture active) — aucun SELECT non nécessaire.

## 3. Politique d'accès vérifiable

```
Tables L1/L2/L3/L4 : SELECT uniquement  (garde d'écriture : INSERT/UPDATE/DELETE/ALTER/DROP/TRUNCATE hors l5_* = exception)
Tables L5          : lecture/écriture
```

La garde (`L5_WRITE_GUARD=block` par défaut) journalise et **bloque** toute
requête en écriture hors `l5_*` — y compris celle d'un futur code modifié.

## 4. Migrations (procédure obligatoire)

- Fichiers : `database/migrations/l5/*.php` uniquement.
- Repository : `l5_migrations` (jamais `migrations`, `migrations_l2`, `l3`, `l4`).
- Commande : **`php artisan l5:migrate`** (vérification statique : préfixe
  `l5_` + opérations destructrices interdites) — jamais `migrate:fresh`,
  `migrate:refresh`, `db:wipe`, `migrate:reset`.
- Vérification : `SHOW TABLES LIKE 'l5_%'` + `SELECT * FROM l5_migrations`.

## 5. Colonnes sensibles

- `l5_social_accounts.access_token` / `refresh_token` : **chiffrés**
  (Laravel Crypt) — non lisibles en SQL direct, jamais affichés.
- `l5_tracking_clicks.ip_hash` : SHA-256 tronqué de l'IP (salt app key) —
  aucune IP en clair.
