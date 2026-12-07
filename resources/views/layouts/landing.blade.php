@props([
    'locale',
    'title',
    'metaDescription' => null,
    'canonical' => null,
    'alternates' => [],
    'switcher' => [],
    'noindex' => true,
    'themeCss' => '',
    'brand' => [],
    'preview' => false,
    'interactive' => false,
])
<!DOCTYPE html>
<html lang="{{ \App\Support\Site::hreflang($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}@if (filled($brand['name'] ?? null)) | {{ $brand['name'] }}@endif</title>
@if ($metaDescription)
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
    {{-- Csak a Theme osztály által ellenőrzött színkódokból összeállított változók. --}}
    <style>{!! $themeCss !!}</style>
    @if ($interactive)
        {{-- Csak kvíz/űrlap esetén: kis saját modul, nincs külső szkript. --}}
        @vite(['resources/css/app.css', 'resources/js/landing.js'])
    @else
        @vite('resources/css/app.css')
    @endif
</head>
<body class="landing min-h-dvh bg-(--bg) text-(--fg) antialiased flex flex-col">
    <a href="#tartalom" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-10 focus:rounded focus:bg-(--bg) focus:px-4 focus:py-3 focus:shadow">{{ __('Ugrás a tartalomra') }}</a>

    @if ($preview)
        <div class="sticky top-0 z-20 bg-amber-300 px-4 py-2 text-center text-sm font-semibold text-slate-900" role="status">
            Előnézet – a mentett munkapéldány, még nem élő oldal.
        </div>
    @endif

    @if (filled($brand['name'] ?? null) || $switcher !== [])
        <header class="border-b border-(--line)">
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4">
                <span class="flex min-h-11 items-center font-semibold">{{ $brand['name'] ?? '' }}</span>
                @if ($switcher !== [])
                    <x-language-switcher :items="$switcher" themed />
                @endif
            </div>
        </header>
    @endif

    <main id="tartalom" class="flex-1">
        {{ $slot }}
    </main>

    <footer class="border-t border-(--line) text-sm text-(--muted)">
        <div class="mx-auto flex max-w-5xl flex-col gap-2 px-4 py-6 sm:flex-row sm:justify-between">
            <span>&copy; {{ now()->year }} {{ $brand['name'] ?? config('app.name') }}</span>
            @if (filled($brand['controller'] ?? null) || filled($brand['privacy_url'] ?? null))
                <span>
                    @if (filled($brand['controller'] ?? null))
                        {{ __('Adatkezelő') }}: {{ $brand['controller'] }}
                    @endif
                    @if (filled($brand['privacy_url'] ?? null))
                        · <a href="{{ $brand['privacy_url'] }}" class="text-(--fg) underline">{{ __('Adatkezelési tájékoztató') }}</a>
                    @endif
                </span>
            @endif
        </div>
    </footer>
</body>
</html>
