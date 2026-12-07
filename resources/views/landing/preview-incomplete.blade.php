<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Előnézet – {{ $title }}</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-slate-50 text-slate-900 antialiased">
    <main class="mx-auto max-w-2xl px-4 py-12">
        <p class="text-sm font-semibold uppercase tracking-wide text-slate-600">Előnézet · {{ \App\Support\Site::localeName($locale) }}</p>
        <h1 class="mt-2 text-2xl font-bold">{{ $title }}</h1>
        <p class="mt-4">Ezen a nyelven még nem teljes a landing, ezért a látogatók sem látnák. Ami hiányzik:</p>
        <ul class="mt-4 list-disc space-y-1 pl-6">
            @foreach ($missing as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </main>
</body>
</html>
