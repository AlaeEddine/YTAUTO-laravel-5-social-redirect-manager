# Architecture L5 — Social Redirect Manager

## Vue d'ensemble

```
L4 (l4_uploads/l4_channels, SELECT seul)
        |
        v
 [Contrat de lecture decouple]  config/ytauto.php l4.*
   L4PublicationReader ──> VideoEligibilityService ──> VideoOfferResolver (L1/L2/L3 SELECT)
        |
        v
 CampaignService (idempotent : 1 campagne / video, unique upload_id)
        |
        v
 EditorialContentService + EditorialTemplates (FR/AR deterministes, garde anti-invention)
        |               └── LlmVariantService (optionnel, desactive par defaut)
        v
 PublicationScheduler (slots L5 + espacement + plafond — AUCUN horaire L4 herite)
        |
        v
 PublishingService ──> Connecteurs : Facebook / LinkedIn (lien cliquable)
        |                        Instagram / TikTok (photo post + bio-link declare)
        v
 TrackingService /r/{token} (destination YouTube verifiee en base, dedup, anti-abus)
        |
        v
 l5:sync (commande unique orchestree par le scheduler + workers queue l5_jobs)
```

## Couches

| Couche | Contenu |
|---|---|
| `app/Services/Publication` | lecture L4, éligibilité, résolution d'offre — SELECT uniquement |
| `app/Services/Campaigns` | campagne idempotente par vidéo |
| `app/Services/Editorial` | contenu FR/AR + variantes + LLM optionnel |
| `app/Services/OAuth` | centre de connexion (state anti-CSRF, tokens chiffrés) |
| `app/Services/Connectors` | 4 connecteurs réels + capacités déclarées + `PublishResult` |
| `app/Services/Tracking` | `/r/{token}`, landing, anti-abus, déduplication |
| `app/Services/Scheduling` | slots + pacer L5 |
| `app/Services/Publishing` | exécution, `unconfirmed`, vérification avant reprise |
| `app/Jobs` | 7 jobs queue (découverte, résolution, génération, publication, refresh, métriques, réconciliation) |
| `app/Console/Commands` | 12 commandes `l5:*` (§10.4) + `l5:migrate` sécurisée + `l5:admin:user` |

## Découplage L4 (règle §6.4)

- Aucune heure, volume ni fréquence codés en dur.
- Éligibilité = état réel (statuts configurables, identifiant YouTube, visibilité publique).
- Le changement de planning L4 n'exige aucune modification L5 ; un changement
  de **schéma** L4 est détecté par `L4PublicationReader::assertSchema()` →
  erreur explicite + adaptation de `config/ytauto.php` uniquement.

## Sécurité

- Garde d'écriture DB (AppServiceProvider) : toute écriture non `l5_*` bloquée.
- Tokens chiffrés (Crypt) ; secrets expurgés dans tous les journaux.
- `l5:migrate` : vérification statique (tables cibles préfixées, opérations
  destructrices interdites) avant toute migration.
- Tracking : destination exclusivement YouTube (liste blanche d'hôtes),
  token aléatoire 14 car., anti-spam IP, robots filtrés, IP hashee.

## Points de vigilance (honnêteté documentée)

- Instagram/TikTok : liens non cliquables → stratégie bio (landing L5).
- Sans `L5_PUBLIC_BASE_URL` : tracking déclaré indisponible (liens directs).
- TikTok non audité : visibilité SELF_ONLY (à lever par audit d'app).
- LinkedIn sans refresh MDP : reconnexion périodique manuelle (60 j).
