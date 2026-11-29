<?php

namespace App\Http\Controllers;

use App\Models\SocialPost;
use App\Services\Editorial\EditorialContentService;
use App\Services\Publishing\PublishingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PostsController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->string('status', '');
        $query = SocialPost::with(['account', 'campaign.video'])->orderByDesc('scheduled_at');

        if ($status->isNotEmpty()) {
            $query->where('status', (string) $status);
        }

        $posts = $query->paginate(50);

        $calendar = SocialPost::whereIn('status', [SocialPost::STATUS_SCHEDULED])
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', now()->startOfDay())
            ->orderBy('scheduled_at')
            ->limit(60)
            ->get()
            ->groupBy(fn ($p) => $p->scheduled_at->format('Y-m-d'));

        return view('l5.pages.posts', [
            'posts' => $posts,
            'calendar' => $calendar,
            'statusFilter' => (string) $status,
            'limits' => app(EditorialContentService::class),
        ]);
    }

    /** Publication immediate (confirme API obligatoire). */
    public function publish(int $postId, Request $request)
    {
        $request->validate(['confirm' => 'accepted']);
        $post = SocialPost::with(['account', 'campaign.video'])->findOrFail($postId);
        $result = app(PublishingService::class)->publishPost($post);

        return back()->with('status', 'Post #'.$post->id.' : '.($result['status'] ?? 'inconnu').' ('.($result['reason'] ?? 'confirmation API').').');
    }

    /** Verification d'un post non confirme (reponse perdue). */
    public function verify(int $postId)
    {
        $post = SocialPost::findOrFail($postId);
        $result = app(PublishingService::class)->verifyUnconfirmedPost($post);
        return back()->with('status', 'Verification post #'.$post->id.' : '.$result['status'].'.');
    }
}
