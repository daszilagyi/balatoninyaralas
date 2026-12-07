{{--
    Saját HTML-es landing befoglaló oldala. A HTML maga egy lezárt (sandbox) keretben fut
    a /keret/… útvonalról; ez az oldal csak a keresőknek szóló adatokat és a platform
    saját „hídját” (html-landing.js) tartalmazza, amely a keretből érkező beküldést
    ellenőrzi és továbbítja. A landing tartalma ide nem kerül.
--}}
<!DOCTYPE html>
<html lang="{{ \App\Support\Site::hreflang($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}@if (filled($brand['name'] ?? null)) | {{ $brand['name'] }}@endif</title>
@if (filled($metaDescription))
    <meta name="description" content="{{ $metaDescription }}">
@endif
@if ($noindex)
    <meta name="robots" content="noindex, nofollow">
@endif
@if ($canonical)
    <link rel="canonical" href="{{ $canonical }}">
@endif
@foreach ($alternates as $hreflang => $url)
    <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $url }}">
@endforeach
    <meta name="color-scheme" content="light dark">
    <style>
        html, body { margin: 0; height: 100%; }
        body { display: flex; flex-direction: column; }
        .mbh-preview { flex: none; background: #fcd34d; color: #0f172a; font: 600 14px/1.4 system-ui, sans-serif; padding: 8px 16px; text-align: center; }
        .mbh-frame { flex: 1; display: block; width: 100%; min-height: 0; border: 0; }
    </style>
    <script type="application/json" id="mbh-config">{!! json_encode($bridge, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
    @vite('resources/js/html-landing.js')
</head>
<body>
@if ($preview)
    <div class="mbh-preview" role="status">Előnézet – a mentett munkapéldány, még nem élő oldal. A kitöltés tesztként tárolódik, levél nem megy ki.</div>
@endif
    <iframe class="mbh-frame" data-mbh-frame src="{{ $frame }}" title="{{ $title }}" sandbox="{{ \App\Landing\HtmlLanding::SANDBOX }}" referrerpolicy="strict-origin"></iframe>
</body>
</html>
