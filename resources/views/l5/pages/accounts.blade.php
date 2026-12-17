@extends('l5.layout')
@section('title', 'Comptes connectés')

@section('content')
<h1>Comptes sociaux — centre de connexion OAuth</h1>
<p class="hint">
    Une fois autorisés, les comptes fonctionnent sans intervention manuelle tant que l'autorisation reste valide.
    URIs de callback à enregistrer dans les consoles développeurs :
    <code>{{ rtrim(config('app.url'), '/') }}/social/{plateforme}/callback</code> — voir <code>docs/OAUTH_SETUP.md</code>.
</p>

@foreach($platforms as $platform => $info)
    <div class="card">
        <h2>{{ ucfirst($platform) }}
            @if(! $info['configured'])<span class="tag failed">non configuré (.env)</span>@else<span class="tag published">configuré</span>@endif
        </h2>

        <table class="tbl caps">
            <tr>
                @foreach($info['capabilities'] as $cap => $value)
                    <td>
                        <span class="cap {{ $value === true ? 'ok' : (is_string($value) ? 'partial' : 'ko') }}">
                            {{ $cap }} =
                            @if($value === true) oui
                            @elseif($value === false) non
                            @elseif(is_string($value)) {{ $value }}
                            @else {{ json_encode($value) }}
                            @endif
                        </span>
                    </td>
                @endforeach
            </tr>
        </table>

        <div style="display:flex;gap:.75rem;align-items:center;margin:.5rem 0 1rem;flex-wrap:wrap">
            <a class="btn {{ $info['configured'] ? '' : 'small' }}" href="{{ route('l5.accounts.connect', $platform) }}">
                Connecter un compte {{ ucfirst($platform) }}
            </a>
            @unless($info['configured'])
                <span class="hint">Configuration OAuth manquante dans <code>.env</code> (client/app credentials {{ $platform }}). Le bouton affichera l'erreur exacte.</span>
            @endunless
        </div>

        <table class="tbl">
            <thead><tr><th>Compte</th><th>ID externe</th><th>Statut</th><th>Expiration token</th><th>Capacités vérifiées</th><th>Dernier contrôle</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($info['accounts'] as $account)
                <tr>
                    <td>{{ $account->label ?? '-' }}</td>
                    <td><code>{{ \Illuminate\Support\Str::limit($account->external_id, 24) }}</code></td>
                    <td><span class="tag {{ $account->status }}">{{ $account->status }}</span></td>
                    <td>{{ $account->token_expires_at?->format('d/m/Y H:i') ?? 'sans expiration documentée' }}</td>
                    <td>{{ collect($account->capabilities ?? [])->filter(fn($v) => $v === true)->keys()->implode(', ') ?: '—' }}</td>
                    <td>{{ $account->last_checked_at?->format('d/m H:i') ?? '—' }}</td>
                    <td>
                        <form method="POST" action="{{ route('l5.accounts.check', [$platform, $account->id]) }}">
                            @csrf <button class="btn small">Contrôler</button>
                        </form>
                        <form method="POST" action="{{ route('l5.accounts.disconnect', [$platform, $account->id]) }}"
                              onsubmit="return confirm('Débrancher ce compte ? L\'historique est conservé.')">
                            @csrf <button class="btn small danger">Débrancher</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="hint">Aucun compte {{ $platform }} connecté.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endforeach
@endsection
