# API Quotas and Limits — YTautomation L5

> Audit 28-29/11/2026 — valeurs documentées uniquement ; toute limite non
> publiée est notée « non publié ». Le pacer L5 applique le minimum prudent.

## 1. Facebook Pages

| Limite | Valeur documentée | Application L5 |
|---|---|---|
| BUC Pages (24 h) | `4800 × Engaged Users` appels/24 h (jetons Page/SU) | quota large ; surveillance des erreurs 32 / 80001 |
| Platform (1 h) | `200 × Users` | idem |
| Erreurs throttling | codes 4, 17, 32 (Pages), 80001/80002, 613 | connecteur : classification retryable → backoff |
| Headers | `X-App-Usage`, `X-Business-Use-Case-Usage` | surveillés dans les journaux |
| Scheduling API | 10 min – 75 j (référence) vs 30 j (guide) | **30 j retenu (prudent)** ; L5 planifie surtout localement |

## 2. Instagram

| Limite | Valeur | Application L5 |
|---|---|---|
| Posts API/24 h | 100 (guide) **vs** 50 (quota_total, référence) — incohérence doc | pacer L5 : **12/24 h par compte** (défaut, configurable) — très en dessous |
| Conteneurs | 400/24 h ; expiration 24 h | 1 conteneur par post |
| Légende | 2200 caractères, 30 hashtags, 20 @ | `EditorialContentService::platformLimits()` |
| Rate limit générique | code 80002 (BUC IG) | classification retryable |

## 3. TikTok

| Limite | Valeur | Application L5 |
|---|---|---|
| Endpoints publish | **6 req/min** par token | sérialisation locale des publications |
| Posts/24 h/compte créateur | ~15 (partagé tous clients) | pacer : 6/24 h |
| Pending shares | 5/24 h | n/a (photo post direct) |
| Client non audité | 5 utilisateurs/24 h + SELF_ONLY | `l5:doctor` affiche la restriction ; audit à soumettre |
| Photo post | ≤ 35 images, PULL_FROM_URL https domaine vérifié | miniature servie par L5 |

## 4. LinkedIn

| Limite | Valeur | Application L5 |
|---|---|---|
| Share on LinkedIn (member) | 150 req/j ; app 100 000 req/j | pacer : 12/24 h |
| Community Mgmt dev tier | 100/j membre, 500/j app | applicable en attendant le standard tier |
| Reset | minuit UTC ; erreurs 429 | backoff exponentiel |
| commentary | 3000 caractères (doc legacy) | limite locale 2900 |

## 5. YouTube Analytics / Reporting (L6)

| Limite | Valeur | Application L6 |
|---|---|---|
| Analytics API | **1 requête = 1 unité** ; chiffres dans la console GCP (non publiés) | compteur `l6_quota_usage` + circuit breaker à seuil configurable |
| Rapports volumineux | traffic source : (vidéos × jours) > 50 000 → erreur | fenêtres courtes + filtres par vidéo |
| Reporting API | « quota usage is not an issue » (téléchargement unique) | jobs créés une fois, CSV téléchargés une fois, rétention 60 j (30 j historique) |
| Google OAuth | access token ~1 h (exemple 3920 s) ; refresh : 6 mois d'inutilisation, Testing mode 7 j | refresh programmé + alarme expiration |

## 6. Pacer L5 (défauts `.env`)

```
L5_PUBLISH_MIN_INTERVAL_MINUTES=45      # espacement par compte
L5_PUBLISH_DAILY_CAP_PER_ACCOUNT=12     # plafond quotidien par compte
L5_PUBLISH_MAX_ATTEMPTS=5               # bornage des retries
L5_DISCOVERY_INTERVAL_MINUTES=5          # polling L4
L5_TRACKING_CLICKS_PER_IP_PER_MIN=20    # anti-spam tracking
```

## 7. Comptage interne (l5_state / l6_quota_usage)

- compteurs quotidiens par compte (cache + l5_state) ;
- journal `l5_api_events` avec statut HTTP de chaque appel ;
- `l5:accounts:check` mesure la santé en direct (6 h) ;
- aucune API appelée en boucle rapprochée : scheduler unique + verrous
  `withoutOverlapping`.
