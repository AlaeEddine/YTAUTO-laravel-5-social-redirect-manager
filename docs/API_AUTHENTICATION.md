# API Authentication — YTautomation L5

> Audit du 28-29/11/2026, sources officielles uniquement. Ce document décrit
> les flux d'authentification **réellement implémentés** dans L5 (et utilisés
> par L6 pour Google) et les exigences à respecter côté consoles développeur.

## 1. Modèle général L5 (centre OAuth)

- **Authorization Code Flow** (jamais de mot de passe social, jamais de
  login automatisé par simulation navigateur, jamais de contournement).
- `state` anti-CSRF généré (40 car.) et stocké 10 min (cache fichier),
  comparaison par `hash_equals` au retour.
- Redirect URI **exacte** déclarée dans chaque console (strict mode).
- Tokens **chiffrés** en base (Laravel Crypt, AES-256-CBC) dans
  `l5_social_accounts` ; jamais affichés dans le dashboard, jamais journalisés
  bruts (expurgation par `ApiEventLogger`).
- Plusieurs comptes par plateforme supportés.
- Détection d'expiration/révocation → suspension **isolée** du compte
  (`expired`/`revoked`), bouton « Reconnecter », campagnes conservées.

## 2. URIs de callback à enregistrer (consoles développeur)

| Plateforme | URI exacte | Notes |
|---|---|---|
| Facebook | `http://l5.ytauto.local/social/facebook/callback` | **HTTPS exigé par Meta pour l'app en production** : basculer sur un domaine public HTTPS dédié avant l'App Review (voir §5). |
| Instagram | `http://l5.ytauto.local/social/instagram/callback` | Idem (Business Login for Instagram). |
| TikTok | `http://l5.ytauto.local/social/tiktok/callback` | TikTok accepte http:// pour les URI enregistrées **en sandbox** ; production : https obligatoire. |
| LinkedIn | `http://l5.ytauto.local/social/linkedin/callback` | LinkedIn autorise http pour localhost/dev ; production : https. |

## 3. Flux par plateforme (implémentés)

### Facebook (Page)
1. Dialog : `https://www.facebook.com/{v}/dialog/oauth` (client_id, redirect_uri, state, scope comma-séparé).
2. Échange : `GET graph.facebook.com/{v}/oauth/access_token` (client_id, client_secret, redirect_uri, code).
3. Long-lived user token : `grant_type=fb_exchange_token` (~60 j).
4. Pages : `GET /me/accounts` → jetons de Page (long-lived, **sans expiration documentée**) — un enregistrement `l5_social_accounts` par Page avec tâche `CREATE_CONTENT`.
5. Permissions demandées : `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`.

### Instagram (Instagram Login)
1. `https://www.instagram.com/oauth/authorize` (client_id, redirect_uri, response_type=code, scope, state).
2. `POST https://api.instagram.com/oauth/access_token` (client_secret).
3. Long-lived : `GET https://graph.instagram.com/access_token?grant_type=ig_exchange_token&client_secret=…` (~60 j).
4. Refresh : `GET https://graph.instagram.com/refresh_access_token?grant_type=ig_refresh_token`.
5. Scopes : `instagram_business_basic`, `instagram_business_content_publish`.

### TikTok (Login Kit v2)
1. `https://www.tiktok.com/v2/auth/authorize/` (client_key, scope, redirect_uri, state).
2. `POST https://open.tiktokapis.com/v2/oauth/token/` (grant_type=authorization_code).
3. Access 2 h ; refresh **180 j, rotation à usage unique** (le nouveau refresh_token remplace immédiatement l'ancien — L6-style stockage systématique après chaque refresh).
4. Scopes : `user.info.basic` (défaut) + `video.publish`.

### LinkedIn (Posts API / organizations)
1. `https://www.linkedin.com/oauth/v2/authorization` (response_type=code, client_id, redirect_uri, state, scope espace-séparé).
2. `POST https://www.linkedin.com/oauth/v2/accessToken` (code 30 min de validité).
3. Access 60 j ; refresh 365 j uniquement pour partenaires MDP approuvés (géré : refresh → exception propre → reconnexion).
4. Scopes : `r_organization_social`, `w_organization_social` (produit Community Management **vetted** — dev tier puis standard).

## 4. Google (utilisé par L6 — deux projets Analytics FR/AR)

1. `https://accounts.google.com/o/oauth2/v2/auth` : client_id, redirect_uri, response_type=code, scope=`https://www.googleapis.com/auth/yt-analytics.readonly`, **access_type=offline**, **prompt=consent**, state.
2. `POST https://oauth2.googleapis.com/token` (grant_type=authorization_code).
3. Refresh : `POST …/token` (grant_type=refresh_token, refresh_token).
4. PKCE : non documenté pour ce flow → sécurité par state + secret (audit).
5. Refresh token : peut cesser après 6 mois sans usage / révocation / mode Testing (7 j) → l6:doctor détecte et propose la reconnexion.

## 5. Exigences HTTPS et app review (à planifier)

| Fournisseur | Exigence documentée | Conséquence opérationnelle |
|---|---|---|
| Meta (FB+IG) | HTTPS obligatoire pour les redirect URIs (depuis 2018) + Business Verification pour Advanced Access | créer un vhost **https** (mkcert ou domaine réel) pour `l5.ytauto.local` OU servir la connexion depuis un domaine public HTTPS ; l'App Review (screencasts par permission) est nécessaire pour publier avec des comptes sans rôle sur l'app |
| TikTok | audit d'app obligatoire pour lever la restriction « clients non audités » (posts SELF_ONLY, 5 users/24 h) | soumettre l'audit avec vidéo démo du flux ; la restriction est affichée par `l5:doctor` tant qu'elle s'applique |
| LinkedIn | produit Community Management « vetted » | demande d'accès dev tier (100/j) puis upgrade standard |
| Google | écran de consentement + projet en mode « Production » recommandé | mode Testing = refresh tokens 7 jours (à éviter pour L6) |

**Ne jamais contourner une exigence OAuth** (master prompt §2.2) : si HTTPS manque, les
connexions se font après mise en place du vhost HTTPS — documenté, pas contourné.

## Annexe — sources consultées (dates de consultation 28-29/11/2026)

- developers.google.com/youtube/analytics (reference/reports/query, metrics, dimensions, channel_reports, data_model) — Last updated 03-16/11/2026
- developers.google.com/youtube/reporting/v1/reference/rest + jobs/create + jobs.reports/list + reports + reports/channel_reports + reports/metrics + full_report_list + guides/authorization
- developers.google.com/identity/protocols/oauth2/web-server, /native-app, /scopes, #expiration
- developers.facebook.com/docs/graph-api (reference/page/feed, changelog, versions, permissions, rate-limiting, facebook-login manual-flow, security, access-tokens, get-long-lived, app-review, business-verification, pages-api/posts)
- developers.facebook.com/docs/instagram-platform (overview, content-publishing, business-login, références ig-user/media et content_publishing_limit)
- developers.tiktok.com/docs/en (login-kit-web, login-kit-overview, oauth-user-access-token-management + get/refresh/revoke, content-posting-api-get-started, reference direct-post/upload-video/photo-post, query-creator-info, content-sharing-guidelines, app-review-guidelines, getting-started-faq, tiktok-api-v2-rate-limit, scopes)
- learn.microsoft.com (posts-api 2026-09, versioning, authorization-code-flow, programmatic-refresh-tokens, getting-access, share-on-linkedin, organization-access-control-by-role, community-management-overview, rate-limits, ugc-post-api, little-text-format)
