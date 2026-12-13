<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * A MailerLite API vékony kliense (https://developers.mailerlite.com/docs/), márkánként
 * külön fiókkal: config/site.php → brands.<márka>.mailerlite. API-kulcs vagy csoport
 * nélkül a kapcsolat ki van kapcsolva, és a forBrand() null.
 *
 * Hibánál RequestException-t vagy ConnectionException-t dob; ezek szövegében személyes
 * adat lehet, ezért naplóba csak a státuszkód kerülhet.
 */
class MailerLite
{
    public const BASE_URL = 'https://connect.mailerlite.com/api';

    /** Rögzített API-változat: a későbbi MailerLite-módosítás ne törje el a kapcsolatot. */
    private const VERSION = '2026-12-13';

    /** A lead saját mezői a MailerLite-ban: kulcs => név (a kulcsot a MailerLite a névből képzi). */
    public const FIELDS = ['nyelv' => 'Nyelv', 'landing' => 'Landing', self::PLAN_FIELD => 'Programterv link'];

    /** A programterv PDF-jének linkje; a frissülése indítja a MailerLite-ban a levelet. */
    public const PLAN_FIELD = 'programterv_link';

    private function __construct(private string $apiKey, private string $groupId) {}

    public static function forBrand(?string $brand): ?self
    {
        return filled(config("site.brands.{$brand}.mailerlite.group_id")) ? self::forSetup($brand) : null;
    }

    /** Csak a beállító parancsnak: a csoport még hiányozhat. */
    public static function forSetup(?string $brand): ?self
    {
        $settings = config("site.brands.{$brand}.mailerlite", []);

        return filled($settings['api_key'] ?? null)
            ? new self($settings['api_key'], (string) ($settings['group_id'] ?? ''))
            : null;
    }

    /**
     * Azok a márkák, amelyeknél a kapcsolat be van állítva.
     *
     * @return list<string>
     */
    public static function brands(): array
    {
        return array_values(array_filter(
            array_keys(config('site.brands', [])),
            fn (string $brand) => self::forBrand($brand) !== null,
        ));
    }

    /**
     * @return array<string, mixed>|null null, ha a cím nincs a fiókban
     */
    public function find(string $email): ?array
    {
        $response = $this->http()->get('/subscribers/'.rawurlencode($email));

        return $response->notFound() ? null : $response->throw()->json('data');
    }

    /**
     * Felvétel vagy frissítés. Állapotot nem küldünk: az új cím a fiók beállítása szerint
     * aktív lesz, vagy megerősítő levelet kap (double opt-in).
     *
     * @param  array<string, string>  $fields
     * @param  string  $campaignGroupId  a landing saját csoportja (a közös csoport mellé)
     */
    public function subscribe(string $email, array $fields, string $campaignGroupId, string $optedInAt, bool $resubscribe = false): void
    {
        $this->http()->post('/subscribers', array_filter([
            'email' => $email,
            'fields' => $fields,
            'groups' => [$this->groupId, $campaignGroupId],
            'opted_in_at' => $optedInAt,
            'resubscribe' => $resubscribe ?: null,
        ], fn (mixed $value) => $value !== null))->throw();
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed> a feliratkozó mezői a mentés után
     */
    public function updateFields(string $subscriberId, array $fields): array
    {
        return (array) $this->http()->put("/subscribers/{$subscriberId}", ['fields' => $fields])->throw()->json('data.fields');
    }

    public function unsubscribe(string $subscriberId): void
    {
        $this->http()->put("/subscribers/{$subscriberId}", ['status' => 'unsubscribed'])->throw();
    }

    /** @return array<string, mixed>|null */
    public function findGroup(string $name): ?array
    {
        return collect($this->http()->get('/groups', ['filter' => ['name' => $name]])->throw()->json('data'))
            ->firstWhere('name', $name);
    }

    /** @return array<string, mixed> */
    public function createGroup(string $name): array
    {
        return $this->http()->post('/groups', ['name' => $name])->throw()->json('data');
    }

    /** @return list<string> a fiók mezőinek kulcsai */
    public function fieldKeys(): array
    {
        return array_column($this->http()->get('/fields', ['limit' => 1000])->throw()->json('data'), 'key');
    }

    /** @return string a létrejött mező kulcsa */
    public function createField(string $name): string
    {
        return $this->http()->post('/fields', ['name' => $name, 'type' => 'text'])->throw()->json('data.key');
    }

    /** @return array<string, mixed>|null */
    public function findWebhook(string $url): ?array
    {
        return collect($this->http()->get('/webhooks')->throw()->json('data'))->firstWhere('url', $url);
    }

    /**
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    public function createWebhook(string $name, string $url, array $events): array
    {
        return $this->http()
            ->post('/webhooks', ['name' => $name, 'url' => $url, 'events' => $events, 'enabled' => true])
            ->throw()
            ->json('data');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withToken($this->apiKey)
            ->withHeaders(['X-Version' => self::VERSION])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }
}
