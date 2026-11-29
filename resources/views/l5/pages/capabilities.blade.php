@extends('l5.layout')
@section('title', 'Matrice des capacités API')

@section('content')
<h1>Matrice des capacités (audit documentaire 2026-11)</h1>
<p class="hint">
    Capacités déclarées par chaque connecteur d'après les documentations officielles consultées
    (voir <code>docs/API_CAPABILITY_MATRIX.md</code> pour les sources et dates).
    Une capacité non documentée est déclarée absente — jamais simulée.
</p>

@foreach($matrix as $platform => $info)
    <div class="card">
        <h2>{{ ucfirst($platform) }}</h2>
        <table class="tbl">
            <thead><tr><th>Capacité</th><th>Valeur déclarée</th></tr></thead>
            <tbody>
            @foreach($info['capabilities'] as $cap => $value)
                <tr>
                    <td>{{ $cap }}</td>
                    <td>
                        @if($value === true)<span class="tag published">oui</span>
                        @elseif($value === false)<span class="tag failed">non</span>
                        @else<span class="tag scheduled">{{ is_scalar($value) ? (string) $value : json_encode($value) }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endforeach
@endsection
