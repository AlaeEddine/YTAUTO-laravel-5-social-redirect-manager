# RECOVERY_PROCEDURES — L5

## INTERDICTIONS ABSOLUES (rappel)

```text
php artisan migrate:fresh     INTERDIT
php artisan migrate:refresh   INTERDIT
php artisan db:wipe           INTERDIT
php artisan migrate:reset     INTERDIT
DROP DATABASE / DROP TABLE / TRUNCATE TABLE   INTERDIT
```

Toute correction passe par une **migration additive** créant/modifiant
uniquement des tables `l5_*`, vérifiée par `l5:migrate`.

## Pannes types

### 1. Migration échouée en cours d'exécution
1. Lire l'erreur exacte (table déjà existante / colonne manquante).
2. Corriger par une **nouvelle migration additive** (jamais rollback).
3. Relancer `php artisan l5:migrate`.
4. Vérifier `SELECT * FROM l5_migrations`.

### 2. Worker arrêté / crash
- Le script `l5-worker.ps1` relance automatiquement (RestartCount 5).
- Vérifier `storage/logs/l5-worker-err.log`.
- Rattrapage : les jobs restent dans `l5_jobs` (ou `l5_failed_jobs`) :
  `php artisan queue:retry all` après correction de la cause.

### 3. Token social révoqué / expiré
- Le compte est isolé (`expired`/`revoked`), campagnes intactes.
- Action : Comptes → « Connecter » à nouveau. Aucune donnée perdue.

### 4. Publication « unconfirmed » (réponse API perdue)
- Ne **jamais** republier directement : `l5:retry` → vérification chez le
  fournisseur (`verifyPublication`) → confirmée (external_id) OU nouvel essai.

### 5. L4 a changé de schéma
- `L4PublicationReader::assertSchema()` lève une erreur explicite.
- Adapter `config/ytauto.php` (section `l4`) — jamais le cœur.
- Si L4 change son planning : **aucune action** (découplage).

### 6. Vidéos manquées (L5 arrêté, planning L4 modifié)
- `php artisan l5:videos:reconcile` (catch-up idempotent, sans doublon).
- Curseur : `SELECT value FROM l5_state WHERE `key`='cursor.l4_uploads_id'`.

### 7. Base inaccessible
- `l5:doctor` : diagnostics (host/db/user). Ne jamais recréer une base
  parallèle : toujours repointer `.env` vers `joboffers`.

### 8. Perte de l'APP_KEY
- Les tokens chiffrés deviennent illisibles (échec decrypt → null) :
  les comptes passent en reconnexion (bouton Connecter) — l'historique
  (campagnes, posts, clics) est conservé en clair, seuls les tokens
  sont perdus.

### 9. Double worker détecté
- Verrou fichier `l5-worker.lock` : le second processus sort seul.
- Si lock orphelin (>2 min) : rafraîchi automatiquement.

### 10. Spam sur /r/{token}
- Rate limit IP par minute (défaut 20) : clics non enregistrés au-delà.
- Désactivation d'un lien : `UPDATE l5_tracking_links SET is_active=0 WHERE token='...'` (table L5, autorisé).
