@extends('l5.layout')
@section('title', 'Campagnes')

@section('content')
<h1>Campagnes (une par vidéo publiée)</h1>

<table class="tbl">
    <thead><tr><th>#</th><th>Vidéo</th><th>Ch.</th><th>Langue</th><th>Offre résolue</th><th>Posts</th><th>Statut</th><th>Actions</th></tr></thead>
    <tbody>
    @forelse($campaigns as $campaign)
        @php($posts = $campaign->posts->count())
        <tr>
            <td>{{ $campaign->id }}</td>
            <td><a href="{{ route('l5.campaigns.show', $campaign->id) }}">{{ \Illuminate\Support\Str::limit($campaign->video?->title ?? 'Video #'.$campaign->upload_id, 46) }}</a></td>
            <td>{{ strtoupper($campaign->channel_code) }}</td>
            <td>{{ strtoupper($campaign->language ?? '-') }}</td>
            <td>{{ $campaign->offer_resolved_at ? 'oui' : '<span class="hint">non (métadonnées vidéo)</span>' }}</td>
            <td>{{ $posts }}</td>
            <td><span class="tag {{ $campaign->status }}">{{ $campaign->status }}</span></td>
            <td class="actions">
                <form method="POST" action="{{ route('l5.campaigns.pause', $campaign->id) }}">
                    @csrf <input type="hidden" name="confirm" value="1">
                    <button class="btn small">{{ $campaign->status === 'paused' ? 'Réactiver' : 'Suspendre' }}</button>
                </form>
                <form method="POST" action="{{ route('l5.campaigns.cancel', $campaign->id) }}"
                      onsubmit="return confirm('Annuler la campagne et ses posts programmés ?')">
                    @csrf <input type="hidden" name="confirm" value="1">
                    <button class="btn small danger">Annuler</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="hint">Aucune campagne : aucune vidéo L4 éligible détectée.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $campaigns->links() }}
@endsection
