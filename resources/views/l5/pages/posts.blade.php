@extends('l5.layout')
@section('title', 'Publications & calendrier')

@section('content')
<div class="page-head">
    <h1>Publications et calendrier L5</h1>
    <div>
        <a class="btn small" href="{{ route('l5.posts') }}">Tous</a>
        <a class="btn small" href="{{ route('l5.posts', ['status' => 'scheduled']) }}">Programmés</a>
        <a class="btn small" href="{{ route('l5.posts', ['status' => 'published']) }}">Publiés</a>
        <a class="btn small" href="{{ route('l5.posts', ['status' => 'failed']) }}">Échecs</a>
        <a class="btn small" href="{{ route('l5.posts', ['status' => 'unconfirmed']) }}">Non confirmés</a>
    </div>
</div>

<div class="card">
    <h2>Calendrier des publications à venir (slots L5)</h2>
    @forelse($calendar as $day => $dayPosts)
        <h3>{{ \Illuminate\Support\Carbon::parse($day)->translatedFormat('l d F Y') }}</h3>
        <table class="tbl">
            @foreach($dayPosts as $post)
                <tr>
                    <th>{{ $post->scheduled_at->format('H:i') }}</th>
                    <td>{{ $post->platform }}</td>
                    <td>{{ $post->account?->label ?? '-' }}</td>
                    <td>{{ \Illuminate\Support\Str::limit($post->campaign?->video?->title ?? 'video', 46) }}</td>
                    <td><span class="tag {{ $post->status }}">{{ $post->status }}</span></td>
                </tr>
            @endforeach
        </table>
    @empty
        <p class="hint">Aucune publication programmée. La planification L5 (slots + espacement) place les posts dès génération.</p>
    @endforelse
</div>

<table class="tbl">
    <thead><tr><th>#</th><th>Plateforme</th><th>Compte</th><th>Ch.</th><th>Variante</th><th>Statut</th><th>Programmé</th><th>Publié</th><th>Erreur</th><th>Actions</th></tr></thead>
    <tbody>
    @forelse($posts as $post)
        <tr>
            <td>{{ $post->id }}</td>
            <td>{{ $post->platform }}</td>
            <td>{{ $post->account?->label ?? '-' }}</td>
            <td>{{ strtoupper($post->locale ?? '-') }}</td>
            <td>{{ $post->variant_tag }}</td>
            <td><span class="tag {{ $post->status }}">{{ $post->status }}</span></td>
            <td>{{ $post->scheduled_at?->format('d/m H:i') ?? '—' }}</td>
            <td>{{ $post->published_at?->format('d/m H:i') ?? '—' }}</td>
            <td class="err">{{ \Illuminate\Support\Str::limit($post->last_error ?? '', 46) }}</td>
            <td>
                @if(in_array($post->status, ['draft','scheduled']))
                    <form method="POST" action="{{ route('l5.posts.publish', $post->id) }}">
                        @csrf <input type="hidden" name="confirm" value="1">
                        <button class="btn small">Publier</button>
                    </form>
                @elseif($post->status === 'unconfirmed')
                    <form method="POST" action="{{ route('l5.posts.verify', $post->id) }}">
                        @csrf <button class="btn small">Vérifier</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="10" class="hint">Aucune publication.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $posts->links() }}
@endsection
