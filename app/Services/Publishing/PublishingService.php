<?php

namespace App\Services\Publishing;

use App\Models\PostEvent;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Connectors\ConnectorManager;
use App\Services\Connectors\PublishResult;
use App\Services\OAuth\OAuthManager;
use App\Services\Scheduling\PublicationScheduler;
use App\Services\Support\ApiEventLogger;
use Illuminate\Support\Facades\Log;

/**
 * Execution des publications sociales.
 *
 * INTEGRITE (§6.11) :
 *  - une publication est reussie UNIQUEMENT si l'API confirme son acceptation ;
 *  - reponse perdue => statut "unconfirmed" + verification AVANT tout nouvel
 *    essai (jamais de renvoi aveugle d'une publication possiblement creee) ;
 *  - token expire/revokes => suspension du SEUL compte concerne, reconnexion
 *    proposee, campagnes conservees ;
 *  - chaque evenement journalise (requete/reponse expurgees des secrets).
 */
class PublishingService
{
    public function __construct(
        private readonly ConnectorManager $connectors,
        private readonly OAuthManager $oauth,
        private readonly PublicationScheduler $scheduler,
    ) {
    }

    public function publishDuePosts(int $limit = 25): array
    {
        $results = ['published' => 0, 'failed' => 0, 'unconfirmed' => 0, 'skipped' => 0, 'details' => []];

        $posts = SocialPost::with(['account', 'campaign.video'])
            ->due()
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get();

        foreach ($posts as $post) {
            $outcome = $this->publishPost($post);
            $key = $outcome['status'] ?? 'skipped';
            $results[$key] = ($results[$key] ?? 0) + 1;
            $results['details'][] = $outcome;
        }

        return $results;
    }

    /** Publication d'un post individuel (utilise par job et dashboard). */
    public function publishPost(SocialPost $post): array
    {
        $account = $post->account;

        if (! $account || $account->status !== 'connected') {
            $post->status = SocialPost::STATUS_FAILED;
            $post->last_error = 'Compte non connecte ou suspendu.';
            $post->save();
            return ['status' => 'failed', 'post_id' => $post->id, 'reason' => 'account_suspended'];
        }

        // Token expire documente comme rafraichissable => refresh d'abord.
        if ($account->tokenIsExpired()) {
            $refreshed = $this->oauth->refreshAccount($account);
            if (! $refreshed) {
                $post->last_error = 'Token expire et non renouvelable : reconnexion requise.';
                $post->save();
                return ['status' => 'failed', 'post_id' => $post->id, 'reason' => 'token_refresh_failed'];
            }
            $account = $account->refresh();
        }

        $connector = $this->connectors->for($post->platform);

        // Capacite clickable_link FALSE => la destination DOIT etre le lien
        // de bio (landing) ; interdiction d'affirmer une redirection directe.
        if (! ($connector->capabilities()['clickable_link'] === true)) {
            $this->switchToBioStrategyIfConfigured($post);
        }

        $post->attempts = (int) $post->attempts + 1;
        $this->recordEvent($post, PostEvent::EVENT_REQUEST, $post->attempts, [
            'platform' => $post->platform,
            'account' => $account->external_id,
            'content_chars' => mb_strlen($post->content_text),
        ]);

        $result = $connector->publish($account, $post);

        $this->recordEvent($post, $result->ok ? PostEvent::EVENT_RESPONSE : PostEvent::EVENT_ERROR, $post->attempts, [
            'http_status' => $result->httpStatus,
            'error_code' => $result->errorCode,
            'error' => $result->errorMessage,
        ]);

        if ($result->ok) {
            $post->status = SocialPost::STATUS_PUBLISHED;
            $post->external_id = $result->externalId;
            $post->permalink_url = $result->permalinkUrl;
            $post->published_at = now();
            $post->last_error = null;
            $post->save();
            $this->scheduler->registerPublishedNow($account);

            return [
                'status' => 'published',
                'post_id' => $post->id,
                'external_id' => $result->externalId,
            ];
        }

        if ($result->ambiguous) {
            $post->status = SocialPost::STATUS_UNCONFIRMED;
            $post->last_error = $result->errorMessage;
            $post->save();
            return ['status' => 'unconfirmed', 'post_id' => $post->id, 'reason' => 'response_lost'];
        }

        if ($result->needsReauth) {
            $this->oauth->markAccountRevoked($account, $result->errorMessage ?? 'reauth requise');
            $post->last_error = $result->errorMessage;
            $post->save();
            return ['status' => 'failed', 'post_id' => $post->id, 'reason' => 'needs_reauth'];
        }

        // Echec net : bornage des tentatives.
        $maxAttempts = (int) config('ytauto.publish.max_attempts', 5);
        if ((int) $post->attempts >= $maxAttempts) {
            $post->status = SocialPost::STATUS_FAILED;
        }
        $post->last_error = $result->errorMessage;
        $post->save();

        return ['status' => 'failed', 'post_id' => $post->id, 'reason' => $result->errorCode ?? 'http_error'];
    }

    /**
     * Verification d'une publication "unconfirmed" (reponse perdue) :
     * recherche chez le fournisseur ; si retrouvee => confirmee (pas de
     * doublon), sinon => retour en "scheduled" avec nouvel essai borne.
     */
    public function verifyUnconfirmedPost(SocialPost $post): array
    {
        $account = $post->account;
        $connector = $this->connectors->for($post->platform);
        $this->recordEvent($post, PostEvent::EVENT_VERIFY, $post->attempts, []);

        $found = $connector->verifyPublication($account, $post);
        if ($found !== null && $found->ok) {
            $post->status = SocialPost::STATUS_PUBLISHED;
            $post->external_id = $found->externalId;
            $post->published_at = now();
            $post->last_error = null;
            $post->save();
            return ['status' => 'confirmed', 'post_id' => $post->id];
        }

        if ($found === null) {
            // Indetermine : maintien en unconfirmed + delai de securite.
            $post->scheduled_at = now()->addMinutes((int) config('ytauto.publish.unconfirmed_hold_minutes', 30));
            $post->save();
            return ['status' => 'indeterminate', 'post_id' => $post->id];
        }

        // Confirme NON creee : nouvel essai programme (borne).
        $post->status = SocialPost::STATUS_SCHEDULED;
        $post->scheduled_at = now()->addMinutes(10);
        $post->save();
        return ['status' => 'retry_scheduled', 'post_id' => $post->id];
    }

    private function switchToBioStrategyIfConfigured(SocialPost $post): void
    {
        $bio = app(\App\Services\Tracking\TrackingService::class)->bioLink($post->locale);
        if ($bio !== null && $post->link_type !== 'bio') {
            $post->link_url = $bio;
            $post->link_type = 'bio';
            $post->save();
        }
    }

    private function recordEvent(SocialPost $post, string $event, int $attempt, array $context): void
    {
        PostEvent::create([
            'post_id' => $post->id,
            'account_id' => $post->account_id,
            'event' => $event,
            'attempt' => $attempt,
            'http_status' => $context['http_status'] ?? null,
            'error_code' => isset($context['error_code']) ? substr((string) $context['error_code'], 0, 64) : null,
            'request_excerpt' => isset($context['platform']) ? json_encode($context) : null,
            'response_excerpt' => isset($context['error']) ? mb_substr((string) $context['error'], 0, 1000) : null,
        ]);
    }
}
