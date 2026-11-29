@extends('l5.layout')
@section('title', 'Paramètres')

@section('content')
<h1>Paramètres L5 (scheduling propre, découplé de L4)</h1>

<div class="grid2">
    <div class="card">
        <h2>Pacer de publication (lecture .env)</h2>
        <table class="tbl">
            <tr><th>Intervalle min. / compte</th><td>{{ $pacer['min_interval_minutes'] }} minutes</td></tr>
            <tr><th>Plafond quotidien / compte</th><td>{{ $pacer['daily_cap_per_account'] }} posts</td></tr>
            <tr><th>Tentatives max / post</th><td>{{ $pacer['max_attempts'] }}</td></tr>
        </table>
        <p class="hint">Ajustez via <code>.env</code> (L5_PUBLISH_*) puis relancez les workers.</p>

        <h2>Slots L5 (calendrier interne)</h2>
        <table class="tbl">
            <thead><tr><th>Locale</th><th>Plateforme</th><th>Jour</th><th>Heure</th><th>Max</th><th>Actif</th><th></th></tr></thead>
            <tbody>
            @forelse($slots as $slot)
                <tr>
                    <td>{{ $slot->locale ?? 'toutes' }}</td>
                    <td>{{ $slot->platform ?? 'toutes' }}</td>
                    <td>{{ ['dim','lun','mar','mer','jeu','ven','sam'][$slot->weekday] ?? $slot->weekday }}</td>
                    <td>{{ $slot->time_of_day }}</td>
                    <td>{{ $slot->max_posts }}</td>
                    <td>{{ $slot->is_active ? 'oui' : 'non' }}</td>
                    <td class="actions">
                        <form method="POST" action="{{ route('l5.settings.slots.toggle', $slot->id) }}">@csrf <button class="btn small">{{ $slot->is_active ? 'Désactiver' : 'Activer' }}</button></form>
                        <form method="POST" action="{{ route('l5.settings.slots.delete', $slot->id) }}">@csrf <button class="btn small danger">Suppr.</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="hint">Aucun slot : publication en flux continu (espacement seul). Aucun horaire L4 hérité.</td></tr>
            @endforelse
            </tbody>
        </table>

        <form method="POST" action="{{ route('l5.settings.slots.store') }}" class="form-inline">
            @csrf
            <select name="locale"><option value="">toutes</option><option value="fr">fr</option><option value="ar">ar</option></select>
            <select name="platform"><option value="">toutes</option><option value="facebook">facebook</option><option value="instagram">instagram</option><option value="tiktok">tiktok</option><option value="linkedin">linkedin</option></select>
            <select name="weekday">@for($d=0;$d<7;$d++)<option value="{{ $d }}">{{ ['dim','lun','mar','mer','jeu','ven','sam'][$d] }}</option>@endfor</select>
            <input type="time" name="time_of_day" required>
            <input type="number" name="max_posts" value="1" min="1" max="50" required>
            <button class="btn small">Ajouter slot</button>
        </form>
    </div>

    <div class="card">
        <h2>Paramètres metier (l5_settings)</h2>
        <table class="tbl">
            <thead><tr><th>Clé</th><th>Valeur</th><th>Description</th></tr></thead>
            <tbody>
            @forelse($settings as $setting)
                <tr>
                    <td><code>{{ $setting->key }}</code></td>
                    <td>{{ \Illuminate\Support\Str::limit(json_encode($setting->value, JSON_UNESCAPED_UNICODE) ?? '', 60) }}</td>
                    <td class="hint">{{ \Illuminate\Support\Str::limit($setting->description ?? '', 48) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="hint">Aucun paramètre enregistré.</td></tr>
            @endforelse
            </tbody>
        </table>
        <form method="POST" action="{{ route('l5.settings.update') }}" class="form-grid">
            @csrf
            <input name="key" placeholder="clé" required>
            <input name="value" placeholder="valeur (JSON ou texte)" required>
            <input name="description" placeholder="description">
            <button class="btn small">Enregistrer</button>
        </form>
    </div>
</div>
@endsection
