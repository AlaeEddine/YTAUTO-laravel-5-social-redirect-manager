# API Capability Matrix — YTautomation L5 (audit documentaire)

> Audit réalisé le **28-29/11/2026** sur les documentations officielles citées ligne par ligne.
> Règle appliquée (master prompt §4.3) : **une fonctionnalité non documentée ou non autorisée n'est jamais présentée comme disponible.**
> Chaque ligne indique la source officielle consultée et la décision d'intégration (voir `API_INTEGRATION_DECISIONS.md`).

## 1. YouTube Analytics API v2 (lecture L6 — informations transverses)

| Élément | Exigence | Valeur documentée | Source |
|---|---|---|---|
| Fournisseur | — | Google | developers.google.com/youtube/analytics |
| API / endpoint | — | `GET https://youtubeanalytics.googleapis.com/v2/reports` (aucun body) | /youtube/analytics/reference/reports/query |
| Métriques | cœur | views, engagedViews, estimatedMinutesWatched, averageViewDuration, averageViewPercentage, likes, comments, shares, subscribersGained, subscribersLost | /youtube/analytics/metrics + channel_reports |
| Rétention | combinaison valide | dimensions=`elapsedVideoTimeRatio`, metrics=`audienceWatchRatio,relativeRetentionPerformance` (+ startedWatching/stoppedWatching/totalSegmentImpressions), filters=`video==ID` (1 seule vidéo) — 100 points/vidéeo **confirmés** | dimensions + channel_reports |
| Appareils | dimension | `deviceType` : DESKTOP, GAME_CONSOLE, MOBILE, TABLET, TV, AUTOMOTIVE, WEARABLE, UNKNOWN_PLATFORM — metrics valides : views, engagedViews, estimatedMinutesWatched | dimensions + channel_reports |
| Auth | OAuth 2.0 | scope `https://www.googleapis.com/auth/yt-analytics.readonly` (monétaire : variante `-monetary`) ; bandeau : reports.query exige aussi `youtube.readonly` | reports/query + guides/authorization |
| Quota | 1 requête = 1 unité ; limites visibles dans la console GCP (aucun chiffre publié) | data_model « Quota usage » |
| Erreurs | 400 « The query is not supported » (combinaisons invalides) ; 403 (métriques monétaires hors YPP) | channel_reports, revision history |

## 2. YouTube Reporting API v1 (lecture L6 — portée de chaîne / miniatures)

| Élément | Valeur documentée | Source |
|---|---|---|
| Base | `https://youtubereporting.googleapis.com/v1` | /youtube/reporting/v1/reference/rest |
| reportTypes.list | `GET /v1/reportTypes` | même source |
| jobs.create / list | `POST /v1/jobs` / `GET /v1/jobs` | reference/rest/v1/jobs |
| jobs.reports.list | `GET /v1/jobs/{jobId}/reports` (params createdAfter, pageSize…) | reference/rest/v1/jobs.reports/list |
| Téléchargement | `GET {downloadUrl}` avec en-tête Authorization (Accept-Encoding: gzip) | reference/rest/v1/jobs.reports + /v1/reports |
| Rapports de portée | **`channel_reach_basic_a1`** (dim. date, channel_id, video_id ; metrics `video_thumbnail_impressions`, `video_thumbnail_impressions_ctr`) et **`channel_reach_combined_a1`** (+ traffic_source_type, traffic_source_detail, operating_system, device_type) | /v1/reports/channel_reports + full_report_list |
| Périodicité | quotidien, période de 24 h (minuit–23h59 PST) ; disponibilité du 1er rapport ≤ 24–48 h après création du job | /v1/reports |
| Disponibilité fichiers | 60 jours (historique : 30 jours) ; remplacement/backfill = nouveau rapport avec **nouvel ID**, mêmes startTime/endTime → n'importer que le createTime le plus récent | /v1/reports |
| Auth | scope `yt-analytics.readonly` suffisant (rapports non monétaires) ; chaîne ou content owner authentifié obligatoire | guides/authorization |

## 3. Google OAuth 2.0 (web-server flow — L6)

| Élément | Valeur documentée | Source |
|---|---|---|
| Authorization | `https://accounts.google.com/o/oauth2/v2/auth` (HTTPS) — client_id, redirect_uri, response_type=code, scope, state, access_type=offline, prompt=consent | identity/protocols/oauth2/web-server |
| Token | `POST https://oauth2.googleapis.com/token` (grant_type=authorization_code) ; refresh via `grant_type=refresh_token` | idem |
| Révocation | `POST https://oauth2.googleapis.com/revoke` | idem |
| PKCE | **non documenté pour le web-server flow** (documenté seulement pour apps natives) — la sécurité repose sur state + client_secret | web-server + native-app |
| Durées | access_token `expires_in` (exemple doc 3920 s) ; refresh token invalidé après 6 mois sans usage, révoqué par l'utilisateur, ou projet en mode Testing (7 jours) ; max 100 refresh tokens/compte/client | identity/protocols/oauth2#expiration |

## 4. Facebook Graph API (connecteur L5 — **implémenté**)

| Élément | Valeur documentée | Source |
|---|---|---|
| Version | v27.0 (04/11/2026) ; chaque version ≥ 2 ans | /docs/graph-api + /docs/graph-api/changelog |
| Publication Page | `POST /{page-id}/feed` (message, link) ; `published`, `scheduled_publish_time` (10 min – 75 j, incohérence interne avec le guide qui indique 30 j — retenons 30 j par prudence) | /docs/graph-api/reference/page/feed + /docs/pages-api/posts |
| Aperçu du lien | image récupérée par scraping du lien ; personnalisation `picture`/`thumbnail`/`name`/`description` — `picture` soumis à la propriété du lien par la Page | page/feed « Custom Link Page Post Image » |
| Permissions | `pages_manage_posts` + `pages_read_engagement` + `pages_show_list` ; Page access token ; tâche CREATE_CONTENT | page/feed « Publishing Requirements » |
| Tokens | user court (~1-2 h) → long-lived ~60 j (échange `fb_exchange_token`) ; **Page access token long-lived : sans date d'expiration documentée** | /docs/facebook-login/guides/access-tokens(+get-long-lived) |
| OAuth | `https://www.facebook.com/{v}/dialog/oauth` + échange `GET graph.facebook.com/{v}/oauth/access_token` ; `state` anti-CSRF ; **HTTPS obligatoire** ; strict redirect URIs ; **PKCE non documenté** | manual-flow + /docs/facebook-login/security |
| Rate limits | Pages BUC 24 h : `4800 × Engaged Users` ; Platform 1 h : `200 × Users` ; erreurs 4/17/**32**/**80001** (Pages) ; headers X-App-Usage / X-Business-Use-Case-Usage | /docs/graph-api/overview/rate-limiting |
| App review | Advanced Access + **Business Verification** ; screencast par permission ; ongoing review | /docs/app-review + /docs/development/release/business-verification |

## 5. Instagram Platform (connecteur L5 — **implémenté avec capacités réduites déclarées**)

| Élément | Valeur documentée | Source |
|---|---|---|
| Setups | « Instagram API with Instagram Login » (graph.instagram.com, scopes `instagram_business_basic`, `instagram_business_content_publish`) vs Facebook Login (graph.facebook.com, `instagram_basic`+`instagram_content_publish`+`pages_read_engagement`) | /docs/instagram-platform + overview |
| Publication | `POST /{ig-user-id}/media` (conteneur) → polling status_code (FINISHED…) → `POST /{ig-user-id}/media_publish` ; images JPEG ≤ 8 Mo (URL publique HTTPS obligatoire) ; légende ≤ 2200 caractères / 30 hashtags / 20 @ | /docs/instagram-platform/content-publishing + référence ig-user/media |
| **Liens en légende** | **Aucune affirmation explicite dans les docs actuelles** ; comportement produit admis : non cliquables → capacité déclarée `clickable_link=false`, stratégie bio documentée | (NON VÉRIFIÉ — voir §9) |
| Sticker lien Stories | **explicitement non supporté** par l'API : « Publishing stickers (i.e., link, poll, location) is not supported » | référence ig-user/media « Story Limitations » |
| Quotas | 100 posts API/24 h (guide) vs quota_total=50 (référence content_publishing_limit) ; 400 conteneurs/24 h | content-publishing + référence |
| OAuth | `https://www.instagram.com/oauth/authorize` + `POST api.instagram.com/oauth/access_token` ; long-lived : `GET graph.instagram.com/access_token?grant_type=ig_exchange_token` (~60 j) ; refresh `ig_refresh_token` | business-login |
| App review | Advanced Access : App Review + Business Verification | /docs/app-review |

## 6. TikTok Content Posting API v2 (connecteur L5 — **implémenté avec capacités réduites déclarées**)

| Élément | Valeur documentée | Source |
|---|---|---|
| OAuth | `https://www.tiktok.com/v2/auth/authorize/` + `POST https://open.tiktokapis.com/v2/oauth/token/` ; access **2 h** ; refresh **180 j avec rotation à usage unique** ; PKCE requis seulement pour mobile/desktop (pas web) ; scopes `user.info.basic` (défaut), `video.publish`, `video.upload` | /docs/en/oauth-user-access-token-management + login-kit-web |
| Direct post vidéo | `POST /v2/post/publish/video/init/` — **non utilisé par L5 (interdit : aucune vidéo TikTok)** | reference-direct-post |
| Photo post | `POST /v2/post/publish/content/init/` : media_type=PHOTO, post_mode=DIRECT_POST|MEDIA_UPLOAD, PULL_FROM_URL (≤ 35 images HTTPS, domaine vérifié) ; title ≤ 90 runes, description ≤ 4000 runes | reference-photo-post |
| **Lien externe** | **aucun champ URL dans post_info** ; seuls # et @ sont « matchés » ; aucune API pour écrire le bio → capacité `clickable_link=false`, stratégie bio | reference-direct-post + scopes |
| Rate limits | 6 req/min par token sur les endpoints publish ; ~15 posts/24 h par compte créateur ; 5 « pending shares »/24 h | pages de référence + content-sharing-guidelines |
| Audit d'app | client non audité : posts **SELF_ONLY** sur comptes privés, 5 utilisateurs/24 h ; levée après audit (vidéo démo) | get-started + app-review-guidelines |

## 7. LinkedIn Posts API (connecteur L5 — **implémenté**)

| Élément | Valeur documentée | Source |
|---|---|---|
| Création | `POST https://api.linkedin.com/rest/posts` ; en-têtes **LinkedIn-Version: YYYYMM** (courant 202611 ; 202609 valide) + `X-Restli-Protocol-Version: 2.0.0` ; réponse 201 + `x-restli-id` | learn…/shares/posts-api + /marketing/versioning |
| Partage de lien | la Posts API **ne scrape pas les URL** : carte article à fournir (title/description/thumbnail) ; lien YouTube placé dans `commentary` (cliquable en tant qu'URL texte) | posts-api « Article Post » |
| Permissions | `w_member_social` (self-service « Share on LinkedIn ») ; `w_organization_social` (rôles ADMINISTRATOR / CONTENT_ADMIN / DIRECT_SPONSORED_CONTENT_POSTER) ; produit Community Management = **vetted** | posts-api + organization-access-control-by-role |
| OAuth | `GET www.linkedin.com/oauth/v2/authorization` + `POST www.linkedin.com/oauth/v2/accessToken` ; code 30 min ; access 60 j ; refresh 365 j (partenaires MDP approuvés) | authorization-code-flow + programmatic-refresh-tokens |
| Rate limits | 429 ; Share on LinkedIn : 150/j membre, 100 000/j app ; reset minuit UTC ; seuils exacts dans le portail | concepts/rate-limits + share-on-linkedin |
| Longueur | commentary ≤ 3000 caractères (documenté sur la page legacy UGC) ; erreur FIELD_LENGTH_TOO_LONG | ugc-post-api + posts-api |

## 8. Décisions par capacité (résumé opérationnel)

| Capacité | Facebook | Instagram | TikTok | LinkedIn |
|---|---|---|---|---|
| publish_text | **oui** | oui (légende) | photo-post uniquement | **oui** |
| publish_image | oui (lien) | oui (image_url public) | oui (PHOTO) | non implémenté |
| clickable_link | **oui** | **non** (bio) | **non** (bio) | **oui** (URL texte) |
| preview_card | oui (scraping) | non | non | partiel (article manuel) |
| api_scheduling | oui (non utilisé) | non | non | non |
| read_metrics | **oui** | non documenté | non documenté | non documenté |
| refresh_token | Page tokens sans expiration | oui (ig_refresh) | oui (rotation 180 j) | MDP uniquement |

## 9. Points NON VÉRIFIÉS (déclarés comme tels dans l'application)

1. « Les URLs ne sont pas cliquables dans les captions Instagram » : **absent des docs actuelles** (comportement produit unanimement constaté). Capacité déclarée false **par prudence documentaire**.
2. PKCE Facebook/Instagram/LinkedIn/Google(web-server) : **non documenté** → non activé, sécurité par state + client_secret.
3. Chiffres de quota YouTube Analytics API : non publiés (console GCP seule).
4. Quota Instagram 100 vs 50 posts/24 h : incohérence interne des docs Meta → pacer L5 conservateur (50/24 h configurable).
5. Conditions exactes du lien TikTok en bio (compte business, ≥ 1000 abonnés) : docs développeur muettes — action manuelle utilisateur documentée.

Sources complètes et dates de consultation : voir `API_AUTHENTICATION.md` (annexe sources).
