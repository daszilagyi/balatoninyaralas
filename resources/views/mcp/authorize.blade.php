{{-- Claude (MCP-kliens) hozzáférésének jóváhagyása a bejelentkezett admin-felhasználó nevében. --}}
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Hozzáférés engedélyezése – {{ config('app.name') }}</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto flex min-h-dvh max-w-md items-center px-4 py-10">
        <div class="w-full rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h1 class="text-xl font-bold">Hozzáférés engedélyezése</h1>
            <p class="mt-3">
                A(z) <strong>{{ $client->name }}</strong> szeretne a te nevedben dolgozni a(z) {{ config('app.name') }} rendszerben
                (<span class="break-all">{{ $user->email }}</span>):
            </p>
            <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-700 dark:text-slate-300">
                <li>landingeket készíthet és módosíthat (mindig munkapéldányba, előnézettel),</li>
                <li>képeket tölthet fel, összesítőket kérhet le,</li>
                @if ($user->mcp_can_publish)
                    <li>a kérésedre publikálhat és archiválhat.</li>
                @else
                    <li>publikálni nem tud (ezt adminisztrátor engedélyezheti).</li>
                @endif
            </ul>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-400">
                A leadek személyes adataihoz nem fér hozzá. A hozzáférést bármikor visszavonhatod a Claude beállításaiban.
            </p>

            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row">
                <form method="post" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="min-h-11 w-full rounded-md border border-slate-300 px-4 py-2 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">
                        Elutasítom
                    </button>
                </form>
                <form method="post" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                    @csrf
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="min-h-11 w-full rounded-md bg-slate-900 px-4 py-2 font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900">
                        Engedélyezem
                    </button>
                </form>
            </div>
        </div>
    </main>
</body>
</html>
