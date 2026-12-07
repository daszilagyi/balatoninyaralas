@php(app()->setLocale(\App\Support\Site::isLocale($locale) ? $locale : \App\Support\Site::defaultLocale()))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $messages === [] ? __('Köszönjük!') : __('Valami hiányzik') }}</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-white text-slate-900 antialiased">
    {{-- JavaScript nélküli beküldés válasza. A landing.js esetén ez nem jelenik meg. --}}
    <main class="mx-auto max-w-xl px-4 py-12">
        @if ($messages === [])
            <h1 class="text-2xl font-bold">{{ __('Köszönjük, megkaptuk!') }}</h1>
            <p class="mt-3">{{ __('Hamarosan jelentkezünk a megadott e-mail-címen.') }}</p>
            @if (! empty($result ?? null))
                <x-landing.result-card :result="$result" />
            @endif
        @else
            <h1 class="text-2xl font-bold">{{ __('Valami hiányzik') }}</h1>
            <ul class="mt-4 list-disc space-y-1 pl-6">
                @foreach ($messages as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
        @if (is_string($back) && str_starts_with($back, rtrim((string) config('app.url'), '/').'/'))
            <p class="mt-6"><a href="{{ $back }}" class="underline">{{ __('Vissza az oldalra') }}</a></p>
        @endif
    </main>
</body>
</html>
