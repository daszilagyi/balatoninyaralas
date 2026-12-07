<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Képek feltöltése</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-white text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-xl px-4 py-10">
        <h1 class="text-2xl font-bold">Képek feltöltése</h1>

        @if ($uploaded !== [])
            <div class="mt-6 rounded-lg border border-green-600/40 bg-green-50 p-4 dark:bg-green-950/40" role="status">
                <p class="font-semibold">Kész! {{ count($uploaded) }} kép feltöltve.</p>
                <p class="mt-1">Most írd vissza Claude-nak: <strong>„Feltöltöttem a képeket.”</strong></p>
                <ul class="mt-3 grid grid-cols-3 gap-2">
                    @foreach ($uploaded as $item)
                        <li>
                            @if ($item['thumb'])
                                <img src="{{ $item['thumb'] }}" alt="" width="240" height="160" class="h-auto w-full rounded">
                            @endif
                            <span class="mt-1 block truncate text-xs text-slate-600 dark:text-slate-400">{{ $item['nev'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($failed !== [])
            <div class="mt-6 rounded-lg border border-red-600/40 bg-red-50 p-4 dark:bg-red-950/40" role="alert">
                <p class="font-semibold">Ezek nem sikerültek:</p>
                <ul class="mt-2 list-disc pl-5">
                    @foreach ($failed as $item)
                        <li>@if ($item['nev'] !== '')<strong>{{ $item['nev'] }}</strong>: @endif{{ $item['hiba'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p class="mt-6">Válaszd ki vagy húzd ide a képeket (JPG, PNG vagy WebP, képenként legfeljebb {{ \App\Models\Image::MAX_UPLOAD_KB / 1024 }} MB, egyszerre legfeljebb {{ \App\Http\Controllers\ImageUploadController::MAX_FILES }}). A fekvő, nagy felbontású kép a legjobb.</p>

        <form method="post" action="{{ $action }}" enctype="multipart/form-data" class="mt-4">
            <label for="kepek" class="flex min-h-40 cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 p-6 text-center hover:border-slate-500 dark:border-slate-700">
                <span class="font-semibold">Képek kiválasztása</span>
                <span class="mt-1 text-sm text-slate-600 dark:text-slate-400">telefonon a galériából vagy fényképezővel</span>
                <input id="kepek" name="kepek[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required class="mt-4 max-w-full text-sm">
            </label>
            <button type="submit" class="mt-4 min-h-12 w-full rounded-md bg-slate-900 px-5 py-3 font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900">
                Feltöltés
            </button>
        </form>

        <p class="mt-6 text-sm text-slate-600 dark:text-slate-400">Ez a link csak neked szól, és {{ \App\Http\Controllers\ImageUploadController::LINK_HOURS }} óráig érvényes. Ne küldd tovább.</p>
    </main>
</body>
</html>
