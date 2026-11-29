@extends('l5.layout')
@section('title', 'Campagne #'.$campaign->id)

@section('content')
<div class="page-head">
    <h1>Campagne #{{ $campaign->id }} — {{ $campaign->video?->title }}</h1>
    <span class="tag {{ $campaign->status }}">{{ $campaign->status }}</span>
</div>

<div class="grid2">
    <div class="card">
        <h2>Destination (règle : redirection vers la VIDEO)</h2>
        <table class="tbl">
            <tr><th>Vidéo YouTube</th><td><a href="{{ $campaign->video?->youtube_url }}" rel="noopener nofollow" target="_blank">{{ $campaign->video?->youtube_url ?? 'non résolue' }}</a></td></tr>
            <tr><th>Chaîne</th><td>{{ strtoupper($campaign->channel_code) }} · langue {{ strtoupper($campaign->language ?? '-') }}</td></tr>
            <tr><th>Upload L4</th><td>#{{ $campaign->upload_id }} · miniature {{ $campaign->video?->thumbnail_path ? 'réutilisée' : 'absente' }}</td></tr>
            <tr><th>Créée</th><td>{{ $campaign->created_at->format('d/m/Y H:i') }}</td></tr>
        </table>

        <h3>Contexte éditorial (données réelles uniquement)</h3>
        @if($campaign->offer_resolved_at)
            <table class="tbl">
                @foreach(\Illuminate\Support\Arr::only($campaign->editorial_context ?? [], ['title','company','location','contract_type','experience','salary_min','salary_max','human_salary']) as $key => $val)
                    @if($val)
                        <tr><th>{{ $key }}</th><td>{{ \Illuminate\Support\Str::limit(is_scalar($val) ? (string)$val : json_encode($val), 90) }}</td></tr>
                    @endif
                @endforeach
            </table>
        @else
            <p class="hint">Offre non résolue : contenu éditorial construit uniquement à partir des métadonnées réelles de la vidéo. Aucune donnée inventée.</p>
        @endif
    </div>

    <div class="card">
        <h2>Clics (attribution)</h2>
        <table class="tbl">
            <tr><th>Par plateforme</th><td>
                @forelse($clicksByPlatform as $row)
                    {{ $row['platform'] }} : {{ $row['n'] }} ({{ $row['u'] }} uniques) ·
                @empty
                    aucun clic enregistré
                @endforelse
            </td></tr>
            <tr><th>Par post</th><td>
                @forelse($clicksByPost as $postId => $n)
                    post #{{ $postId }} : {{ $n }} ·
                @empty
                    —
                @endforelse
            </td></tr>
        </table>
        <p class="hint">Attribution "post" uniquement pour les clics sur lien de post ; les vues de landing (bio) sont comptées séparément et jamais attribuées à un post.</p>
    </div>
</div>

<div class="card">
    <h2>Publications de la campagne</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Plateforme</th><th>Compte</th><th>Variante</th><th>Type de lien</th><th>Statut</th><th>Programmé</th><th>Publié</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($campaign->posts as $post)
            <tr>
                <td>{{ $post->id }}</td>
                <td>{{ $post->platform }}</td>
                <td>{{ $post->account?->label ?? '-' }}</td>
                <td>{{ $post->variant_tag }}</td>
                <td>{{ $post->link_type }}</td>
                <td><span class="tag {{ $post->status }}">{{ $post->status }}</span></td>
                <td>{{ $post->scheduled_at?->format('d/m H:i') ?? '—' }}</td>
                <td>{{ $post->published_at?->format('d/m H:i') ?? '—' }}</td>
                <td>
                    @if(in_array($post->status, ['draft','scheduled']))
                        <form method="POST" action="{{ route('l5.posts.publish', $post->id) }}">
                            @csrf <input type="hidden" name="confirm" value="1">
                            <button class="btn small">Publier</button>
                        </form>
                    @elseif($post->status === 'unconfirmed')
                        <form method="POST" action="{{ route('l5.posts.verify', $post->id) }}">
                            @csrf
                            <button class="btn small">Vérifier</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="hint">Aucun post : aucun compte connecté compatible au moment de la génération.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Contenu des posts</h2>
    @forelse($campaign->posts as $post)
        <details>
            <summary>Post #{{ $post->id }} · {{ $post->platform }} · {{ $post->variant_tag }}</summary>
            <pre class="content">{{ $post->content_text }}</pre>
        </details>
    @empty
        <p class="hint">—</p>
    @endforelse
</div>
@endsection
