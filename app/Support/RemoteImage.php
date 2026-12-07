<?php

namespace App\Support;

use App\Models\Image;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Kép letöltése nyilvános https-címről ideiglenes fájlba, a szerver belső
 * hálózatának védelmével: csak nyilvános IP-címre csatlakozik (minden
 * átirányításnál újraellenőrizve, a feloldott címre rögzítve), méret- és időkorláttal.
 */
class RemoteImage
{
    public const MAX_REDIRECTS = 3;

    public const TIMEOUT = 20;

    /** @var (callable(string): list<string>)|null Tesztben felülírható DNS-feloldó. */
    public static $resolver = null;

    /** @var (callable(string, string): array{status: int, location: ?string, body: string})|null Tesztben felülírható letöltő. */
    public static $fetcher = null;

    /**
     * @return string Az ideiglenes fájl útja; a hívó törli.
     */
    public function download(string $url, string $field = 'url'): string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $ip] = $this->check($url, $field);

            try {
                $response = (self::$fetcher ?? $this->fetch(...))($url, $ip);
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable) {
                throw ValidationException::withMessages([$field => "A képet nem sikerült letölteni innen: {$host}. Ellenőrizd, hogy a link nyilvános és közvetlenül a képre mutat."]);
            }

            if (in_array($response['status'], [301, 302, 303, 307, 308], true) && $response['location']) {
                $url = $this->absolute($response['location'], $url);

                continue;
            }
            if ($response['status'] !== 200) {
                throw ValidationException::withMessages([$field => "A kép nem érhető el (a szerver válasza: {$response['status']}). Ellenőrizd a linket."]);
            }

            $path = tempnam(sys_get_temp_dir(), 'kep');
            file_put_contents($path, $response['body']);

            return $path;
        }

        throw ValidationException::withMessages([$field => 'A link túl sokszor irányít tovább; adj meg közvetlen képlinket.']);
    }

    /**
     * @return array{0: string, 1: string} host és a nyilvános IP-cím
     */
    private function check(string $url, string $field): array
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw ValidationException::withMessages([$field => 'Csak nyilvános https:// kezdetű képlink adható meg.']);
        }

        $ips = (self::$resolver ?? $this->resolve(...))($host);
        if ($ips === []) {
            throw ValidationException::withMessages([$field => "Nem található ez a cím: {$host}."]);
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw ValidationException::withMessages([$field => 'Ez a cím nem nyilvános weboldal; csak nyilvános képlink adható meg.']);
            }
        }

        return [$host, $ips[0]];
    }

    /**
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }

    /**
     * Egy kérés a megadott IP-címre rögzítve (DNS-újrakötés ellen), átirányítás követése nélkül.
     *
     * @return array{status: int, location: ?string, body: string}
     */
    private function fetch(string $url, string $ip): array
    {
        $host = parse_url($url, PHP_URL_HOST);
        $body = '';
        $tooLarge = false;
        $limit = Image::MAX_UPLOAD_KB * 1024;

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => ["{$host}:443:".(str_contains($ip, ':') ? "[{$ip}]" : $ip)],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'mybalatonholiday-kepletolto/1.0',
            CURLOPT_HTTPHEADER => ['Accept: image/avif,image/webp,image/png,image/jpeg,*/*;q=0.5'],
            CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$body, &$tooLarge, $limit) {
                $body .= $chunk;
                if (strlen($body) > $limit) {
                    $tooLarge = true;

                    return 0;
                }

                return strlen($chunk);
            },
        ]);
        $location = null;
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, string $header) use (&$location) {
            if (stripos($header, 'location:') === 0) {
                $location = trim(substr($header, 9));
            }

            return strlen($header);
        });

        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($tooLarge) {
            throw ValidationException::withMessages(['url' => 'A kép túl nagy: legfeljebb '.(Image::MAX_UPLOAD_KB / 1024).' MB lehet.']);
        }
        if ($ok === false) {
            throw new \RuntimeException('letöltési hiba');
        }

        return ['status' => $status, 'location' => $location, 'body' => $body];
    }

    private function absolute(string $location, string $base): string
    {
        if (str_starts_with($location, '//')) {
            return 'https:'.$location;
        }
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = $parts['scheme'].'://'.$parts['host'];

        return str_starts_with($location, '/') ? $origin.$location : $origin.rtrim(dirname($parts['path'] ?? '/'), '/').'/'.$location;
    }
}
