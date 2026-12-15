<?php

namespace App\Mcp\Tools;

use App\Mcp\McpError;
use App\Models\Landing;
use App\Models\McpLog;
use App\Models\UrlSlug;
use App\Models\User;
use App\Support\Site;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Minden MCP-eszköz közös kerete:
 * - csak az admin-felületre is beléphető felhasználó nevében fut (ADMIN_EMAILS);
 * - minden hívás naplózva (mcp_logs), a paraméterekből csak összefoglaló;
 * - a hibák emberi nyelvű, magyar, mezőpontos üzenetként mennek vissza Claude-nak,
 *   hogy maga javíthassa és újraküldhesse.
 */
abstract class McpTool extends Tool
{
    /**
     * Az eszköz valódi munkája. Hiba esetén McpError-t (vagy ValidationException-t) dob.
     */
    abstract protected function run(Request $request, User $user): Response;

    /** Sikeres hívásnál a naplóba kerülő megjegyzés (pl. hány lead adata ment ki). */
    protected ?string $logNote = null;

    public function handle(Request $request): Response
    {
        $started = hrtime(true);
        $user = $request->user();
        $message = null;
        $this->logNote = null;

        try {
            if (! $user instanceof User || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
                throw new McpError('Ehhez a fiókhoz nincs hozzáférés. Kérd meg a fejlesztőt, hogy vegye fel a belépésre jogosultak közé.');
            }

            $response = $this->run($request, $user);
        } catch (ValidationException $exception) {
            $message = self::validationText($exception);
            $response = Response::error($message);
        } catch (McpError $exception) {
            $message = $exception->getMessage();
            $response = Response::error($message);
        } catch (Throwable $exception) {
            report($exception);
            $message = 'Váratlan hiba történt a szerveren. Próbáld újra; ha ismét előjön, szólj a fejlesztőnek (fejlesztesi_keres).';
            $response = Response::error($message);
        }

        McpLog::query()->forceCreate([
            'user_id' => $user instanceof User ? $user->getKey() : null,
            'tool' => $this->name(),
            'params' => mb_substr($this->summarize($request->all()), 0, 500),
            'ok' => $message === null,
            'message' => mb_substr($message ?? $this->logNote ?? '', 0, 500) ?: null,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'created_at' => now(),
        ]);

        return $response;
    }

    /**
     * A paraméterek naplózható összefoglalója: egyszerű értékek, a nagy szerkezetekből csak a kulcsok.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function summarize(array $arguments): string
    {
        return collect($arguments)
            ->map(fn (mixed $value, string $key) => match (true) {
                is_array($value) => $key.'={'.implode(',', array_slice(array_map('strval', array_keys($value)), 0, 12)).'}',
                is_string($value) => $key.'='.mb_substr($value, 0, 60),
                is_bool($value) => $key.'='.($value ? 'true' : 'false'),
                default => $key.'='.$value,
            })
            ->implode(' ');
    }

    /** A kért landing azonosító alapján, emberi nyelvű hibával. */
    protected function landing(Request $request, string $key = 'id'): Landing
    {
        $id = $request->get($key);
        $landing = is_numeric($id) ? Landing::query()->find((int) $id) : null;

        if ($landing === null) {
            throw new McpError("Nincs ilyen landing (azonosító: {$id}). A meglévőket a tartalom_lista eszköz mutatja.");
        }

        return $landing;
    }

    /**
     * A landing azonosító (`id`) vagy a felhasználó által bemásolt cím (`cim`) alapján.
     * Az élő oldal címe (régi slug is), az előnézeti link és a keret címe is felismerhető.
     */
    protected function landingByIdOrUrl(Request $request): Landing
    {
        $url = $request->get('cim');
        if ($url === null || $url === '') {
            return $this->landing($request);
        }
        if (! is_string($url)) {
            throw new McpError('A „cim” egy weboldalcím legyen, pl. https://mybalatonholiday.com/ajanlat/nyaralastervezo.');
        }

        return self::landingFromUrl($url)
            ?? throw new McpError("Ezen a címen nem találok landinget: {$url}. A meglévőket a tartalom_lista eszköz mutatja.");
    }

    /** A cím mögötti landing, vagy null. Más domain címére érthető hibát ad. */
    public static function landingFromUrl(string $url): ?Landing
    {
        $url = trim($url);
        if (! preg_match('~^https?://~i', $url) && preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)+(/|$)~i', $url)) {
            $url = 'https://'.$url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $ownHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $bare = fn (?string $value) => preg_replace('/^www\./', '', mb_strtolower((string) $value));
        if (is_string($host) && $bare($host) !== $bare($ownHost)) {
            throw new McpError("A(z) {$host} oldalai nem ebben a rendszerben vannak; itt csak a(z) {$ownHost} landingjei érhetők el.");
        }

        $path = parse_url($url, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', rawurldecode(is_string($path) ? $path : '')), fn (string $segment) => $segment !== ''));

        // Előnézeti és keret-linkek: /elonezet/{id}/…, /keret/{id}/…, /keret-elonezet/{id}/…
        if (in_array($segments[0] ?? null, ['elonezet', 'keret', 'keret-elonezet'], true) && ctype_digit($segments[1] ?? '')) {
            return Landing::query()->find((int) $segments[1]);
        }

        $locale = Site::defaultLocale();
        if (Site::isLocale($segments[0] ?? null) && Site::prefix($segments[0]) !== '') {
            $locale = array_shift($segments);
        }
        if ($segments === []) {
            return null;
        }

        $slugs = UrlSlug::query()->where('path', implode('/', $segments))->get();
        $slug = $slugs->firstWhere('locale', $locale) ?? $slugs->first();
        $content = $slug?->sluggable;

        return $content instanceof Landing ? $content : null;
    }

    /**
     * Időszak a `napok` vagy a `tol`/`ig` paraméterekből; a vége kizárólagos (az „ig” nap utáni éjfél).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function period(Request $request, int $maxDays, int $defaultDays = 30): array
    {
        $end = ($this->date($request->get('ig'), 'ig') ?? now(config('app.timezone')))->copy()->startOfDay()->addDay();
        $from = $this->date($request->get('tol'), 'tol')?->startOfDay();

        if ($from === null) {
            $days = $request->get('napok') ?? $defaultDays;
            if (! is_int($days) || $days < 1 || $days > $maxDays) {
                throw new McpError("A „napok” 1 és {$maxDays} közötti egész szám legyen.");
            }
            $from = $end->copy()->subDays($days);
        }

        if ($from->greaterThanOrEqualTo($end)) {
            throw new McpError('A kezdőnap („tol”) nem lehet későbbi, mint az utolsó nap („ig”).');
        }
        if ($from->diffInDays($end) > $maxDays) {
            throw new McpError("Legfeljebb {$maxDays} napos időszak kérhető le egyszerre.");
        }

        return [$from, $end];
    }

    private function date(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $date = is_string($value) ? Carbon::createFromFormat('!Y-m-d', $value, config('app.timezone')) : false;
        } catch (Throwable) {
            $date = false;
        }

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new McpError("A(z) „{$field}” dátumot ÉÉÉÉ-HH-NN alakban add meg (pl. 2027-05-01).");
        }

        return $date;
    }

    /**
     * Validációs hibák listája úgy, hogy Claude mezőnként javíthassa.
     */
    public static function validationText(ValidationException $exception): string
    {
        $lines = collect($exception->errors())
            ->map(fn (array $messages, string $key) => "- {$key}: {$messages[0]}")
            ->implode("\n");

        return "A mentés nem sikerült, ezeket kell javítani (a mező útvonala, majd a hiba):\n{$lines}";
    }
}
