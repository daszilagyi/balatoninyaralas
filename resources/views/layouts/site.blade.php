@props([
    'locale',
    'title',
    'metaDescription' => null,
    'canonical' => null,
    'alternates' => [],
    'switcher' => [],
])
<!DOCTYPE html>
<html lang="{{ \App\Support\Site::hreflang($locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('app.name') }}</title>
@if ($metaDescription)
    <meta name="description" content="{{ $metaDescription }}">
@endif
@unless (\App\Support\Site::indexable())
    <meta name="robots" content="noindex, nofollow">
@endunless
@if ($canonical)
    <link rel="canonical" href="{{ $canonical }}">
@endif
@foreach ($alternates as $hreflang => $url)
    <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $url }}">
@endforeach
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-white text-slate-900 antialiased flex flex-col">
    <a href="#tartalom" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-10 focus:rounded focus:bg-white focus:px-4 focus:py-3 focus:shadow">{{ __('Ugrás a tartalomra') }}</a>

    <header class="border-b border-slate-200">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-4">
            <a href="{{ \App\Support\Site::url($locale) }}" class="flex min-h-11 items-center font-semibold text-sky-900 no-underline">{{ config('app.name') }}</a>
            <x-language-switcher :items="$switcher" />
        </div>
    </header>

    <main id="tartalom" class="mx-auto w-full max-w-3xl flex-1 px-4 py-8 sm:py-12">
        {{ $slot }}
    </main>

    <footer class="border-t border-slate-200 text-sm text-slate-600">
        <div class="mx-auto max-w-3xl px-4 py-6">
            &copy; {{ now()->year }} {{ config('app.name') }}
        </div>
    </footer>
</body>
</html>
