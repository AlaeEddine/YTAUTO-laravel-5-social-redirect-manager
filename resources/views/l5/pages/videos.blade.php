@extends('l5.layout')
@section('title', 'Vidéos détectées')

@section('content')
<div class="page-head">
    <h1>Vidéos détectées (découverte autonome L4)</h1>
    <form method="POST" action="{{ route('l5.videos.reconcile') }}">
        @csrf
        <input type="hidden" name="confirm" value="1">
        <button class="btn">Rattraper les vidéos manquantes</button>
    </form>
</div>
<p class="hint">
    Chaînes L4 actives : @foreach($channels as $ch)<span class="tag">{{ strtoupper($ch->code) }} — {{ $ch->label }}</span> @endforeach
    · Aucune dépendance au planning L4 : la lecture se fait sur l'état réel des publications.
</p>

<table class="tbl">
    <thead>
    <tr><th>#</th><th>Upload L4</th><th>Ch.</th><th>Langue</th><th>Titre</th><th>Video ID</th><th>Résolution</th><th>Vérifiée</th><th>Campagne</th></tr>
    </thead>
    <tbody>
    @forelse($videos as $video)
        <tr>
            <td>{{ $video->id }}</td>
            <td>{{ $video->upload_id }}</td>
            <td>{{ strtoupper($video->channel_code) }}</td>
            <td>{{ strtoupper($video->language ?? '-') }}</td>
            <td>{{ \Illuminate\Support\Str::limit($video->title ?? '-', 44) }}</td>
            <td><code>{{ \Illuminate\Support\Str::limit($video->youtube_video_id ?? '—', 20) }}</code></td>
            <td><span class="tag {{ $video->resolution_status }}">{{ $video->resolution_status }}</span></td>
            <td>{{ $video->last_checked_at?->format('d/m H:i') ?? '—' }}</td>
            <td>
                @if($video->campaigns->isNotEmpty())
                    <a href="{{ route('l5.campaigns.show', $video->campaigns->first()->id) }}">voir</a>
                @else
                    <span class="hint">—</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="9" class="hint">Aucune vidéo détectée pour l'instant.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $videos->links() }}
@endsection
