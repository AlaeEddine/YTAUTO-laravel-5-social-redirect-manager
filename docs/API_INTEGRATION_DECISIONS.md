# API Integration Decisions — YTautomation L5

> Décisions prises **après** l'audit documentaire (§4.3 du master prompt).
> Principe : implémenter ce qui est réellement supporté ; adapter ce qui
> exige une stratégie alternative documentée ; déclarer non supporté le
> reste — sans jamais simuler.

## D1 — Facebook : IMPLÉMENTER (connecteur complet)

- **Décision** : connecteur « link post » complet : `POST /{page-id}/feed`
  avec `message` + `link` (URL YouTube ou tracking).
- CTA/bénéfice : texte ; aperçu généré par le scraping du lien ; `picture`
  non utilisé (le lien n'est pas possédé par la Page → condition documentée
  non remplie).
- Métriques : `read_metrics=true` (`post_impressions`, `post_impressions_unique`,
  `post_clicks`) — seule plateforme documentée comme mesurable.
- Prérequis utilisateur : App Review + Business Verification pour Advanced
  Access (comptes sans rôle sur l'app) — sinon fonctionne avec des
  utilisateurs avec rôle sur l'app (dev).

## D2 — LinkedIn : IMPLÉMENTER (post texte + URL)

- **Décision** : `POST /rest/posts` (commentary + URL YouTube en texte,
  auteur = organisation gérée). Le lien est cliquable en tant qu'URL texte.
- **Adaptation documentée** : carte « article » non implémentée (exige
  title/description/thumbnail fournis manuellement + urn image) → la
  capacité `preview_card` est déclarée **partielle**.
- `read_metrics=false` (non documenté dans le périmètre approuvé) : aucune
  statistique plateforme affichée pour LinkedIn.

## D3 — Instagram : ADAPTER (bio-link strategy, capacité déclarée)

- Fait documenté : publication image (conteneur + media_publish) ; légende
  sans lien cliquable (comportement produit, non documenté noir sur blanc) ;
  sticker lien Stories non supporté par l'API.
- **Décision honnête (§6.6)** :
  - capacité `clickable_link=false` → L5 **n'affirme jamais** une redirection directe ;
  - le CTA éditorial utilise la stratégie « lien en bio » ;
  - la landing page L5 (`/videos/{fr|ar}`) sert d'URL de profil, posée une
    fois manuellement par l'opérateur (l'API ne gère pas le bio) ;
  - l'image publiée est la miniature réelle de la vidéo, servie par
    `L5_PUBLIC_BASE_URL/asset/{videoId}` (requis : HTTPS public).
  - attribution des clics : vues de landing (bio) comptées à part,
    **jamais attribuées à un post**.
- Si aucun domaine public HTTPS : les posts Instagram sont marqués
  `image_url_absente` (échec documenté, pas de publication fantôme).

## D4 — TikTok : ADAPTER (photo post + bio-link, audit d'app requis)

- Fait documenté : photo post (`/v2/post/publish/content/init/`) sans aucun
  champ URL ; seuls hashtags/mentions sont « matchés » ; bio en lecture seule.
- **Décision** :
  - L5 n'uploade **aucune vidéo** TikTok (interdit §6.6) ;
  - publication photo (miniature servie par L5, domaine vérifié TikTok) ;
  - `clickable_link=false` + CTA « lien en bio » uniquement ;
  - `requires_app_audit=true` : sans audit TikTok, les posts restent
    SELF_ONLY/prives — signalé par `l5:doctor`, à lever par l'audit d'app.
- Si le domaine public HTTPS ou la vérification d'URL manque : posts marqués
  en échec explicite (`image_url_absente` / `url_ownership_unverified`).

## D5 — Tracking : implémenter avec déclaration d'indisponibilité

- Si `L5_PUBLIC_BASE_URL` est vide :
  - liens YouTube **directs** dans les posts (aucune URL .local publiée) ;
  - tracking **déclaré indisponible** dans le dashboard et les campagnes ;
  - aucun clic présenté comme mesuré.
- Domaine configuré : `/r/{token}` avec destination exclusivement issue de
  la base, restreinte aux hôtes YouTube, déduplication 24 h, anti-spam IP,
  robots filtrés, aucune donnée personnelle.

## D6 — Éditorial : déterministe par défaut, LLM optionnel

- Variantes FR/AR **adaptées** (darija pour AR), jamais traduites mécaniquement.
- Garde anti-invention : chaque champ inséré provient du contexte réel de
  l'offre (L1 via L2/L4) ; champs absents omis.
- LLM optionnel (défaut OFF) : réécriture de variantes ; filtre de cohérence
  (rejet si montant non présent dans le contexte apparaît en sortie).

## D7 — L4 : contrat de lecture découplé (aucune écriture)

- Découverte par état (`status` publié + `youtube_video_id` + `youtube_url`),
  **jamais** par le calendrier (08:00/20:00 non codés nulle part).
- Comportement sans URL : état `awaiting_url`, resolution via polling, URL
  jamais fabriquée depuis un id.
- Changement de planning L4 : aucun impact (config seule si colonnes L4
  évoluent → erreur explicite `l4:doctor`).
- `l4_social_posts` (publications natives L4) : **jamais modifiées ni
  recréées** par L5 (§6.5).

## D8 — Non supporté / refusé (déclarations explicites)

| Fonctionnalité | Statut | Motif documentaire |
|---|---|---|
| Upload vidéo TikTok/YouTube par L5 | **interdit** | master prompt §6.6/§1.5 |
| Lien cliquable en légende Instagram | **non supporté** | comportement produit ; doc muette |
| Sticker lien Stories Instagram | **non supporté** | doc explicite : non supporté par l'API |
| Lien cliquable TikTok | **non supporté** | aucun champ URL dans l'API |
| CTA bouton Facebook customisé | non implémenté | dépend du link ownership + domain |
| Scheduling natif FB | non utilisé | L5 planifie localement (découplage) |
| PKCE OAuth social | non activé | non documenté chez Meta/LinkedIn/TikTok(web) |

## D9 — L6 (synthèse — détail dans l'app L6)

- 2 projets Google Cloud Analytics **nouveaux** (FR/AR), séparés des 2
  projets d'upload L4 ; scope `yt-analytics.readonly` ; offline access.
- Analytics API (rétention 100 points, deviceType) + Reporting API
  (channel_reach_basic_a1 / combined : impressions + CTR miniatures).
- Aucune écriture L1-L4 ; export des recommandations par contrat JSON
  versionné (endpoints consultables), pas d'écriture directe.
