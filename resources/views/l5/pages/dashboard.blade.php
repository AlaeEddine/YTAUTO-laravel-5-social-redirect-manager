@extends('l5.layout')
@section('title', 'Vue générale')

@section('content')
<div class="page-head">
    <h1>Vue générale — acquisition de trafic social</h1>
    <form method="POST" action="{{ route('l5.videos.reconcile') }}">
        @csrf
        <input type="hidden" name="confirm" value="1">
        <button class="btn">Forcer une reconciliation</button>
    </form>
</div>

<div class="kpis">
    @foreach([
        'Vidéos détectées' => [$kpi['videos_detected'], 'vues'],
        'Destinations résolues' => [$kpi['videos_resolved'], 'vues'],
        'Campagnes actives' => [$kpi['campaigns_active'], 'vues'],
        'Posts créés' => [$kpi['posts_created'], 'vues'],
        'Posts publiés' => [$kpi['posts_published'], 'vues'],
        'Posts programmés' => [$kpi['posts_scheduled'], 'vues'],
        'Posts en échec' => [$kpi['posts_failed'], 'vues'],
        'Non confirmés' => [$kpi['posts_unconfirmed'], 'vues'],
    ] as $label => [$value, $suffix])
        <div class="kpi">
            <div class="kpi-value">{{ number_format($value, 0, ',', ' ') }}</div>
            <div class="kpi-label">{{ $label }}</div>
        </div>
    @endforeach
</div>

<div class="grid2">
    <div class="card">
        <h2>Comptes sociaux</h2>
        <p>
            {{ $kpi['accounts_connected'] }} connecté(s) ·
            @if($kpi['accounts_problem'] > 0)
                <span class="ko">{{ $kpi['accounts_problem'] }} à traiter (expiration/révocation)</span>
            @else
                <span class="ok">aucun problème détecté</span>
            @endif
        </p>
        <p><a class="btn small" href="{{ route('l5.accounts') }}">Gérer les comptes et OAuth</a></p>
        <h3>Trafic vers les chaînes (clics trackés)</h3>
        @if($trackingAvailable)
            <table class="tbl">
                <tr><th>Clics total</th><td>{{ number_format($clicksTotal) }}</td></tr>
                <tr><th>Clics uniques</th><td>{{ number_format($clicksUnique) }}</td></tr>
                <tr><th>Vers chaîne FR</th><td>{{ number_format($frClicks) }}</td></tr>
                <tr><th>Vers chaîne AR</th><td>{{ number_format($arClicks) }}</td></tr>
                @forelse($clicksByPlatform as $row)
                    <tr><th>Clics {{ $row['platform'] }}</th><td>{{ number_format($row['n']) }}</td></tr>
                @endforelse
            </table>
        @else
            <p class="hint">Tracking <strong>indisponible</strong> : <code>L5_PUBLIC_BASE_URL</code> n'est pas configuré.
                Les publications utilisent des liens YouTube directs ; les clics ne sont pas mesurés
                (information affichée telle quelle dans les campagnes).</p>
        @endif
    </div>

    <div class="card">
        <h2>Dernières campagnes</h2>
        <table class="tbl">
            <thead><tr><th>Video</th><th>Ch.</th><th>Langue</th><th>Statut</th></tr></thead>
            <tbody>
            @forelse($recentCampaigns as $campaign)
                <tr>
                    <td><a href="{{ route('l5.campaigns.show', $campaign->id) }}">{{ \Illuminate\Support\Str::limit($campaign->video?->title ?? 'Video #'.$campaign->upload_id, 48) }}</a></td>
                    <td>{{ strtoupper($campaign->channel_code) }}</td>
                    <td>{{ strtoupper($campaign->language ?? '-') }}</td>
                    <td><span class="tag {{ $campaign->status }}">{{ $campaign->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="hint">Aucune video publiée détectée pour l'instant — la découverte tourne.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Dernières publications</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Plateforme</th><th>Compte</th><th>Ch.</th><th>Statut</th><th>Programmé / publié</th></tr></thead>
        <tbody>
        @forelse($recentPosts as $post)
            <tr>
                <td>{{ $post->id }}</td>
                <td>{{ $post->platform }}</td>
                <td>{{ $post->account?->label ?? '-' }}</td>
                <td>{{ strtoupper($post->locale ?? '-') }}</td>
                <td><span class="tag {{ $post->status }}">{{ $post->status }}</span></td>
                <td>{{ $post->published_at?->format('d/m H:i') ?? $post->scheduled_at?->format('d/m H:i') ?? '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="hint">Aucune publication générée : connectez un compte social puis lancez <code>l5:campaigns:generate</code>.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
