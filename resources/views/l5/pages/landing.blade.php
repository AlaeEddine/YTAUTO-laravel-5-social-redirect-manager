<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,follow">
    <title>{{ $locale === 'ar' ? 'فرص العمل بالمغرب — آخر الفيديوهات' : 'Emplois au Maroc — dernières vidéos' }}</title>
    <link rel="stylesheet" href="{{ rtrim(config('ytauto.tracking.public_base_url'), '/') }}/css/app.css">
</head>
<body class="landing {{ $locale === 'ar' ? 'rtl' : '' }}">
<header class="landing-head">
    <span class="badge">YT</span>
    <h1>{{ $locale === 'ar' ? 'فرص العمل بالمغرب — عرض كامل بالفيديو' : 'Offres d\'emploi au Maroc — présentation complète en vidéo' }}</h1>
    <nav>
        <a href="/videos/fr">Français</a> · <a href="/videos/ar">العربية / الدارجة</a>
    </nav>
</header>

<main>
    @if($videos->isEmpty())
        <p class="hint">{{ $locale === 'ar' ? 'لا توجد فيديوهات متاحة حاليا.' : 'Aucune vidéo disponible pour le moment.' }}</p>
    @endif

    <div class="video-grid">
        @foreach($videos as $video)
            <a class="video-card" href="{{ $video->youtube_url }}" rel="noopener nofollow">
                @if($video->thumbnail_path && is_file($video->thumbnail_path))
                    <img src="/asset/{{ $video->youtube_video_id }}" alt="" loading="lazy">
                @endif
                <span class="video-title">{{ \Illuminate\Support\Str::limit($video->title ?? '—', 80) }}</span>
                <span class="video-meta">{{ strtoupper($video->channel_code) }} · {{ $video->meta['published_at'] ?? '' }}</span>
            </a>
        @endforeach
    </div>
</main>

<footer class="foot">
    {{ $locale === 'ar' ? 'رابط الملف الشخصي — الصفحة العمومية' : 'Lien de profil — page publique L5' }}
</footer>
</body>
</html>
