<?php

namespace App\Http\Controllers;

use App\Models\Video;
use App\Services\Connectors\ConnectorManager;
use App\Services\Publication\L4PublicationReader;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

class VideosController extends Controller
{
    public function index()
    {
        $videos = Video::orderByDesc('id')->paginate(50);

        return view('l5.pages.videos', [
            'videos' => $videos,
            'channels' => collect(app(L4PublicationReader::class)->activeChannels()),
        ]);
    }

    /** Reconciliation manuelle (catch-up) declenchee depuis le dashboard. */
    public function reconcile(Request $request)
    {
        $request->validate(['confirm' => 'accepted']);
        \App\Jobs\ReconcileCampaigns::dispatch();
        return redirect()->route('l5.videos')->with('status', 'Reconciliation lancee : les videos manquantes seront rattrapees (sans doublons).');
    }

    /** Matrice des capacites documentees par plateforme. */
    public function capabilities(ConnectorManager $connectors)
    {
        return view('l5.pages.capabilities', ['matrix' => $connectors->capabilityMatrix()]);
    }

    /** Journal des erreurs API (posts + oauth), secrets expurges. */
    public function errors()
    {
        $postEvents = \App\Models\PostEvent::orderByDesc('id')->limit(100)->get();
        $apiEvents = \App\Models\ApiEvent::orderByDesc('id')->limit(100)->get();

        return view('l5.pages.errors', compact('postEvents', 'apiEvents'));
    }
}
