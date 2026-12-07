<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Leiratkozás az ajánlatokról') }}</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-white text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-xl px-4 py-12">
        @if ($done)
            <h1 class="text-2xl font-bold">{{ __('Leiratkoztál') }}</h1>
            <p class="mt-3">{{ __('Többé nem küldünk neked ajánlatokat és újdonságokat (:brand). A már kért ajánlatodat ettől függetlenül megkapod.', ['brand' => $brand['name'] ?? config('app.name')]) }}</p>
        @else
            <h1 class="text-2xl font-bold">{{ __('Leiratkozás az ajánlatokról') }}</h1>
            <p class="mt-3">{{ __('Biztosan nem kérsz több ajánlatot és újdonságot (:brand) e-mailben?', ['brand' => $brand['name'] ?? config('app.name')]) }}</p>
            <form method="post" action="{{ $action }}" class="mt-6">
                <button type="submit" class="min-h-11 rounded-md bg-slate-900 px-5 py-2.5 font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900">
                    {{ __('Igen, leiratkozom') }}
                </button>
            </form>
        @endif
    </main>
</body>
</html>
