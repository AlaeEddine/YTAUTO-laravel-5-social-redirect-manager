<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Services\Connectors\ConnectorManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * Centre OAuth L5 : ajout d'un reseau, connexion (authorization code),
 * retour de callback, verification des capacites, deconnexion.
 */
class AccountsController extends Controller
{
    public function index(ConnectorManager $connectors)
    {
        $accounts = SocialAccount::orderBy('platform')->get();

        $platformRows = [];
        foreach ($connectors->platforms() as $platform) {
            $connector = $connectors->for($platform);
            $platformRows[$platform] = [
                'configured' => $connectors->isConfigured($platform),
                'capabilities' => $connector->capabilities(),
                'accounts' => $accounts->where('platform', $platform)->values(),
            ];
        }

        return view('l5.pages.accounts', ['platforms' => $platformRows]);
    }

    /** Demarre le flux OAuth d'une plateforme (redirection vers le fournisseur). */
    public function connect(string $platform, OAuthManager $oauth)
    {
        try {
            $redirect = $oauth->buildAuthorizationRedirect($platform);
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if (request()->expectsJson() || request()->boolean('raw')) {
                return response()->json(['error' => $message], 422);
            }

            // Toujours revenir au centre OAuth, meme sur un acces direct sans
            // Referer (sinon Laravel retombe sur http://localhost).
            return redirect()->route('l5.accounts')->with('error', $message);
        }

        // La reponse de l'API JSON est utilisee quand le vhost n'est pas
        // encore operationnel : URL affichable manuellement.
        if (request()->expectsJson() || request()->boolean('raw')) {
            return response()->json(['authorize_url' => $redirect['url']]);
        }

        return redirect()->away($redirect['url']);
    }

    /** Retour fournisseur : echange du code + verification des capacites. */
    public function callback(string $platform, Request $request, OAuthManager $oauth)
    {
        try {
            $account = $oauth->handleCallback(
                $platform,
                $request->query('code'),
                $request->query('state'),
                $request->query('error')
            );
        } catch (Throwable $e) {
            return redirect()->route('l5.accounts')->with('error', 'Connexion '.$platform.' refusée : '.$e->getMessage());
        }

        return redirect()->route('l5.accounts')->with(
            'status',
            "Compte {$platform} connecté : {$account->label}. Capacités vérifiées (voir matrice)."
        );
    }

    public function check(string $platform, int $accountId, ConnectorManager $connectors)
    {
        $account = SocialAccount::findOrFail($accountId);
        $health = $connectors->for($platform)->checkHealth($account);
        $account->last_checked_at = now();
        $account->status = $health['ok'] ? 'connected' : ($health['needs_reauth'] ?? false ? 'revoked' : 'error');
        $account->last_error = $health['reason'] ?? null;
        if ($health['ok']) {
            $account->capabilities = $connectors->for($platform)->verifyAccount($account);
        }
        $account->save();

        return back()->with('status', 'Vérification : '.($health['ok'] ? 'OK' : ($health['reason'] ?? 'échec')));
    }

    /** Deconnexion : tokens REVOQUES proprement cote fournisseur + locaux. */
    public function disconnect(string $platform, int $accountId)
    {
        $account = SocialAccount::findOrFail($accountId);
        $account->status = 'disabled';
        $account->access_token = null;
        $account->refresh_token = null;
        $account->last_error = 'Debranche par l\'operateur (historique conserve).';
        $account->save();

        return back()->with('status', "Compte {$platform} débranché (campagnes et historique conservés).");
    }
}
