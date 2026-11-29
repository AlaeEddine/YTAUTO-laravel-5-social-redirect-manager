# YTautomation L5 — Social Redirect Manager

Couche 5 de l'écosystème YTautomation : **acquisition de trafic social vers
les vidéos YouTube déjà publiées par L4** (jamais de production vidéo, jamais
d'upload, jamais de modification L1-L4).

## Installation (Windows / XAMPP / base partagée `joboffers`)

```bat
deploy\install-l5.bat
```
Puis : vhost (`deploy\apache\httpd-l5.conf`), tâches Windows
(`deploy\workers\install-l5-tasks.ps1`), comptes sociaux (dashboard → Comptes).

## Commandes essentielles

```bat
php artisan l5:doctor          :: diagnostic complet (aucune écriture)
php artisan l5:migrate         :: migration SÉCURISÉE (tables l5_* uniquement)
php artisan l5:sync            :: cycle complet (découverte → publication)
php artisan l5:videos:discover
php artisan l5:videos:reconcile
php artisan l5:campaigns:generate
php artisan l5:publish
php artisan l5:retry
php artisan l5:oauth:status
php artisan l5:accounts:check
php artisan l5:analytics:sync
php artisan l5:tracking:stats
php artisan l5:admin:user
php artisan test               :: tests de logique pure
```

## Documentation

- `docs/API_CAPABILITY_MATRIX.md` — audit documentaire des 5 plateformes (2026-11)
- `docs/API_AUTHENTICATION.md` — flux OAuth réels + URIs à déclarer
- `docs/API_QUOTAS_AND_LIMITS.md` — limites documentées + pacer L5
- `docs/API_INTEGRATION_DECISIONS.md` — décisions d'implémentation/adapter/refus
- `docs/ARCHITECTURE_L5.md`, `docs/DATABASE_SCHEMA.md`
- `docs/WINDOWS_DEPLOYMENT.md`, `docs/QUEUE_OPERATIONS.md`
- `docs/OAUTH_SETUP.md`, `docs/PRODUCTION_CHECKLIST.md`, `docs/RECOVERY_PROCEDURES.md`

## Règles inviolables appliquées par le code

1. Base unique `joboffers` ; tables `l5_*` uniquement ; garde d'écriture active.
2. Aucune écriture L1-L4 ; `l4_*` en lecture seule.
3. Migration sécurisée uniquement (`l5:migrate`) — aucune opération destructive.
4. Queue isolée (`l5_jobs`, `l5_failed_jobs`, `l5_job_batches`).
5. Redirection vers la **vidéo** YouTube (jamais l'offre d'origine).
6. Découverte par l'état réel des publications (aucune heure/volume codé).
7. Publication confirmée par l'API uniquement ; `unconfirmed` vérifié avant reprise.
8. Capacités déclarées par plateforme ; liens non cliquables jamais simulés.
9. Tracking public uniquement avec `L5_PUBLIC_BASE_URL` (sinon déclaré indisponible).
10. Tokens chiffrés ; secrets expurgés des journaux.
