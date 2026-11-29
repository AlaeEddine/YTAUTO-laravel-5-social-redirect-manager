# OAUTH_SETUP — L5 (centre de connexion sociale)

## 1. Créer les applications développeur

| Plateforme | Console | Produit/permission à demander |
|---|---|---|
| Facebook | developers.facebook.com/apps | Page posting : `pages_show_list`, `pages_manage_posts`, `pages_read_engagement` (App Review + **Business Verification** pour Advanced Access) |
| Instagram | console Meta (même app si Business Login for Instagram) | `instagram_business_basic`, `instagram_business_content_publish` |
| TikTok | developers.tiktok.com | Login Kit + Content Posting API ; scope `video.publish` ; **audit d'app** obligatoire pour visibilité publique |
| LinkedIn | linkedin.com/developer/apps | produit « Share on LinkedIn » (self-service, `w_member_social`) ; pour pages entreprise : produit **Community Management** (vetted) `w_organization_social` |

## 2. Renseigner `.env`

```env
L5_FACEBOOK_APP_ID=...
L5_FACEBOOK_APP_SECRET=...
L5_FACEBOOK_GRAPH_VERSION=v27.0

L5_INSTAGRAM_APP_ID=...        # App « Business Login for Instagram »
L5_INSTAGRAM_APP_SECRET=...

L5_TIKTOK_CLIENT_KEY=...
L5_TIKTOK_CLIENT_SECRET=...

L5_LINKEDIN_CLIENT_ID=...
L5_LINKEDIN_CLIENT_SECRET=...
L5_LINKEDIN_API_VERSION=202609
```

## 3. URIs de callback à déclarer exactement

```
http://l5.ytauto.local/social/facebook/callback
http://l5.ytauto.local/social/instagram/callback
http://l5.ytauto.local/social/tiktok/callback
http://l5.ytauto.local/social/linkedin/callback
```

**HTTPS** : exigé par Meta pour l'app en production (et par TikTok pour les
URIs réelles). Prévoir un vhost HTTPS local (mkcert : `l5.ytauto.local`) ou
servir la connexion depuis le domaine public HTTPS. Ne pas modifier les
vhosts L1-L4 (créer les nouveaux seulement).

## 4. Connecter les comptes (dashboard)

1. Comptes → « Connecter un compte {plateforme} ».
2. Autoriser dans le navigateur (propriétaire du compte).
3. Retour automatique : L5 échange le code, **chiffre** les tokens,
   vérifie les **capacités réelles** du compte (matrice affichée).
4. La distribution devient automatique tant que l'autorisation est valide.

## 5. Token : durées documentées et rafraîchissement

| Plateforme | Access | Refresh | Renouvellement automatique |
|---|---|---|---|
| Facebook (Page) | Page token long-lived **sans expiration documentée** | — | no-op + contrôle de santé |
| Instagram | ~60 j (long-lived) | ig_refresh_token | oui (job horaire) |
| TikTok | 2 h | 180 j **rotation unique** | oui — nouveau token stocké à chaque refresh |
| LinkedIn | 60 j | 365 j (MDP approuvé) | sinon : reconnexion via bouton « Reconnecter » |

## 6. Détection de révocation

Toute réponse type 190/401/403 → compte isolé en `revoked`/`expired` +
message dashboard + bouton reconnexion. **Les campagnes et l'historique
restent intacts** ; seul le compte est suspendu.

## 7. Domaine vérifié (TikTok PULL_FROM_URL / Instagram image_url)

Déclarer le préfixe d'URL public `https://go.exemple.ma/asset/` comme
domaine vérifié TikTok ; les miniatures sont servies par cette route
(fichier local L3/L4 servi par le domaine public L5).

## 8. Aucune donnée sensible

- mots de passe sociaux : **jamais** demandés ni stockés ;
- tokens : chiffrés en base, expurgés de tous les journaux ;
- history des autorisations : `l5_api_events` (scope oauth.*, événements).
