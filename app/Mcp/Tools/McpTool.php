<?php

namespace App\Mcp\Tools;

use App\Mcp\McpError;
use App\Models\Landing;
use App\Models\McpLog;
use App\Models\User;
use Filament\Facades\Filament;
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

    public function handle(Request $request): Response
    {
        $started = hrtime(true);
        $user = $request->user();
        $message = null;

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
            'message' => $message === null ? null : mb_substr($message, 0, 500),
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
