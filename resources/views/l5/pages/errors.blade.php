@extends('l5.layout')
@section('title', 'Erreurs & diagnostics')

@section('content')
<h1>Erreurs et journal des API (secrets expurgés)</h1>

<div class="card">
    <h2>Événements de publication</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Post</th><th>Événement</th><th>Tentative</th><th>HTTP</th><th>Code</th><th>Extrait réponse</th><th>Quand</th></tr></thead>
        <tbody>
        @forelse($postEvents as $event)
            <tr>
                <td>{{ $event->id }}</td>
                <td>{{ $event->post_id ?? '-' }}</td>
                <td>{{ $event->event }}</td>
                <td>{{ $event->attempt }}</td>
                <td>{{ $event->http_status ?? '—' }}</td>
                <td><code>{{ $event->error_code ?? '—' }}</code></td>
                <td class="err">{{ \Illuminate\Support\Str::limit($event->response_excerpt ?? '', 60) }}</td>
                <td>{{ $event->created_at?->format('d/m H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="hint">Aucun événement de publication.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Événements OAuth / connecteurs</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Périmètre</th><th>Événement</th><th>HTTP</th><th>Contexte</th><th>Quand</th></tr></thead>
        <tbody>
        @forelse($apiEvents as $event)
            <tr>
                <td>{{ $event->id }}</td>
                <td>{{ $event->scope }}</td>
                <td>{{ $event->event }}</td>
                <td>{{ $event->http_status ?? '—' }}</td>
                <td class="err">{{ \Illuminate\Support\Str::limit($event->context ?? '', 60) }}</td>
                <td>{{ $event->created_at?->format('d/m H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="hint">Aucun événement OAuth.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Diagnostics système</h2>
    <p>Lancez <code>php artisan l5:doctor</code> pour le diagnostic complet (DB, contrat L4, migrations, connecteurs, tracking).</p>
    <p><a class="btn small" href="{{ route('l5.videos') }}">Vidéos détectées</a>
       <a class="btn small" href="{{ route('l5.capabilities') }}">Matrice des capacités</a></p>
</div>
@endsection
