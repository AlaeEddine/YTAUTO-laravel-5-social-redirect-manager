<?php

namespace App\Services\Connectors;

use App\Models\SocialAccount;
use App\Models\SocialPost;

/**
 * Contrat commun des connecteurs sociaux L5.
 *
 * Chaque connecteur declare EXPLICITEMENT ses capacites (matrice documentee
 * docs/API_CAPABILITY_MATRIX.md, audit du 2026-11) :
 *   publish_text      - publication textuelle
 *   publish_image     - publication image
 *   clickable_link    - lien externe cliquable dans le format publie
 *   preview_card      - apercu du lien genere/utilisable
 *   api_scheduling    - programmation cote fournisseur
 *   read_metrics      - lecture de statistiques du post
 *   refresh_token     - renouvellement automatique du token documente
 *
 * Une capacite NON documentee est declaree false. Aucun connecteur ne
 * simule un lien cliquable inexistant (regle §6.6).
 */
interface ConnectorInterface
{
    /** Nom plateforme : facebook | instagram | tiktok | linkedin */
    public function platform(): string;

    /** Capacites documentees (statiques, source : audit API). */
    public function capabilities(): array;

    /** Capacites REELLES constatees sur le compte connecte. */
    public function verifyAccount(SocialAccount $account): array;

    public function oauthAuthorizeUrl(string $state): string;

    /** @return array{access_token: string, refresh_token?: ?string, expires_at?: ?\Carbon\CarbonInterface, refresh_expires_at?: ?\Carbon\CarbonInterface, external_id: string, label?: ?string, scopes?: array, author_urn?: ?string} */
    public function oauthExchangeCode(string $code): array;

    /** @return array{access_token: string, refresh_token?: string, expires_at?: ?\Carbon\CarbonInterface, refresh_expires_at?: ?\Carbon\CarbonInterface} */
    public function oauthRefresh(SocialAccount $account): array;

    /** Publication : contenu du post + URL de destination verifiee. */
    public function publish(SocialAccount $account, SocialPost $post): PublishResult;

    /** Verification d'une publication "unconfirmed" (reponse perdue). */
    public function verifyPublication(SocialAccount $account, SocialPost $post): ?PublishResult;

    /** Metriques du post si la capacite read_metrics est documentee. */
    public function readMetrics(SocialAccount $account, SocialPost $post): ?array;

    /** Etat de sante du compte (token valide, permissions presentes). */
    public function checkHealth(SocialAccount $account): array;
}
