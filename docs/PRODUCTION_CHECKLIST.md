# PRODUCTION_CHECKLIST — L5

> À cocher avant la mise en fonctionnement (master prompt §Phase 7).

## Environnement

- [ ] PHP ≥ 8.2, extensions pdo_mysql, openssl, mbstring, fileinfo, curl, gd (miniatures)
- [ ] Composer installé ; `composer install --no-dev --optimize-autoloader` en production
- [ ] Base `joboffers` joignable ; `.env` DB identique aux couches existantes (vérifier la connexion réelle L1-L4 et l'aligner)
- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `APP_KEY` générée (chiffrement des tokens) — sauvegardée hors de l'app
- [ ] Fuseau : `APP_TIMEZONE=Africa/Casablanca`

## Base de données (règle absolue)

- [ ] `php artisan l5:doctor` : vert (base, contrat L4, préfixes)
- [ ] `php artisan l5:migrate` exécuté : uniquement des tables `l5_*`
- [ ] `SHOW TABLES LIKE 'l5_%'` conforme à docs/DATABASE_SCHEMA.md
- [ ] `SELECT COUNT(*) FROM l5_migrations` cohérent avec le dossier migrations
- [ ] Aucune table L1-L4 modifiée (comparer `SHOW TABLES` avant/après)
- [ ] Garde d'écriture active (`L5_WRITE_GUARD=block`)

## OAuth / connecteurs

- [ ] URIs callback déclarées dans les 4 consoles (voir OAUTH_SETUP.md)
- [ ] Comptes connectés ; capacités vérifiées (matrice du dashboard)
- [ ] `l5:accounts:check` vert
- [ ] TikTok : audit d'app soumis (sinon restriction SELF_ONLY affichée par doctor)
- [ ] Domaine public HTTPS configuré (`L5_PUBLIC_BASE_URL`) si tracking/asset requis
- [ ] Vérification d'URL TikTok (préfixe /asset/)

## Automatisation Windows

- [ ] Vhosts intégrés (`httpd-l5.conf`), hosts à jour, Apache relancé
- [ ] `install-l5-tasks.ps1` exécuté : 2 tâches planifiées présentes
- [ ] `storage/logs/l5-worker.log` vivant (worker loop)
- [ ] `l5-scheduler.log` vivant (schedule:run)
- [ ] Redémarrage Windows testé → reprise automatique constatée

## Fonctionnement

- [ ] `l5:videos:discover` : vidéos L4 publiées détectées, chaîne/langue corrects
- [ ] Deuxième exécution : **aucun doublon** de campagne
- [ ] Campagne générée : contenu FR (et AR) réel, lien = vidéo YouTube
- [ ] Publication test : confirmation API + `external_id` enregistré
- [ ] `l5:retry` : publications `unconfirmed` vérifiées avant tout renvoi
- [ ] Tracking (si domaine) : `/r/{token}` redirige vers la bonne vidéo, clic enregistré, doublon dédupliqué
- [ ] Sans domaine public : dashboard affiche « tracking indisponible »

## Sécurité

- [ ] Dashboard protégé par login (compte dédié, mot de passe fort)
- [ ] Aucun secret dans `l5_api_events` / `l5_post_events` (expurgation)
- [ ] `CSRF` actif (formulaires) ; sessions fichier
- [ ] `php artisan route:list` : routes publiques limitées à /r, /videos, /asset, /health

## Livraison

- [ ] `php artisan test` (tests unitaires logique pure) verts
- [ ] Rapport final (voir modèle docs §16 du master prompt) rempli
