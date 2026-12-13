<?php

namespace App\Landing;

use App\Support\Site;

/**
 * Saját HTML-ből álló landing: a Claude által megírt teljes HTML-oldal, változtatás nélkül,
 * de **lezárt keretben** (sandbox) fut.
 *
 * Biztonság: a HTML egy saját útvonalon (/keret/…) jön, és ott két réteg zárja el:
 *  - a keretet tartalmazó oldal iframe-je sandbox attribútummal, allow-same-origin nélkül,
 *  - maga a válasz CSP-fejléce (sandbox direktívával is, ha valaki közvetlenül nyitná meg).
 * Így a HTML a böngésző szemében idegen (átlátszatlan) eredetű: nem éri el az admin
 * munkamenetét, a sütiket, a leadeket; hálózatra nem küldhet (connect-src 'none'), külső
 * szkriptet, betűt, képet nem tölthet be. Adatot egyetlen úton adhat át: postMessage-dzsel
 * a befoglaló oldalnak (mbh.submit), amelyet a platform saját kódja ellenőriz és küld tovább.
 */
final class HtmlLanding
{
    /** Egy nyelv HTML-je legfeljebb ennyi bájt. */
    public const MAX_BYTES = 600_000;

    public const MAX_SUBJECT = 120;

    public const MAX_EMAIL_BODY = 2000;

    /** A köszönőlevél (subject, body) és a programterv levelének (plan_…) mezői a hosszkorláttal. */
    private const EMAIL_FIELDS = [
        'subject' => self::MAX_SUBJECT,
        'body' => self::MAX_EMAIL_BODY,
        'plan_subject' => self::MAX_SUBJECT,
        'plan_body' => self::MAX_EMAIL_BODY,
    ];

    /** A keret iframe-jének engedélyei (allow-same-origin szándékosan nincs benne). */
    public const SANDBOX = 'allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation';

    /** Azok a beküldhető kapcsolati mezők, amelyeket a saját HTML használhat (mind nem kötelező, kivéve az e-mailt). */
    public const FORM_FIELDS = [
        'first_name' => false,
        'email' => true,
        'phone' => false,
        'party_size' => false,
        'arrival_date' => false,
        'message' => false,
    ];

    /** A mérési események, amelyeket a keret a dataLayer-be továbbít. */
    public const TRACK_EVENTS = ['quiz_started', 'quiz_step', 'quiz_completed', 'lead', 'offer_click', 'callback_request', 'plan_engaged', 'result_shown'];

    /** @param  array<string, mixed>  $data  A landing munkapéldánya vagy élő adatai. */
    public static function isHtml(array $data): bool
    {
        return is_array($data['html'] ?? null)
            && array_filter($data['html'], fn (mixed $html) => is_string($html) && trim($html) !== '') !== [];
    }

    /**
     * Üres nyelv → null; ha egyik nyelven sincs HTML, a mező null.
     */
    public static function prepare(mixed $html): mixed
    {
        if (! is_array($html)) {
            return $html === '' ? null : $html;
        }

        foreach ($html as $locale => $value) {
            if (is_string($value)) {
                $value = trim(str_replace("\r\n", "\n", $value));
            }
            $html[$locale] = $value === '' ? null : $value;
        }

        return array_filter($html, fn (mixed $value) => $value !== null) === [] ? null : $html;
    }

    public static function prepareEmail(mixed $email): mixed
    {
        if (! is_array($email)) {
            return $email;
        }

        foreach ($email as $locale => $texts) {
            if (! is_array($texts)) {
                continue;
            }
            foreach ($texts as $key => $value) {
                if (is_string($value)) {
                    $value = trim(str_replace("\r\n", "\n", $value));
                    $texts[$key] = $value === '' ? null : $value;
                }
            }
            $email[$locale] = array_filter($texts, fn (mixed $value) => $value !== null) ?: null;
        }

        $email = array_filter($email, fn (mixed $value) => $value !== null);

        return $email === [] ? null : $email;
    }

    /**
     * Mentéskori hibák: formátum, méret, külső források (amelyeket a keret úgyis letiltana),
     * blokkok és saját HTML együtt.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function errors(array $data): array
    {
        $errors = self::emailErrors($data['email'] ?? null);
        $html = $data['html'] ?? null;

        if ($html === null) {
            return $errors;
        }

        if (! is_array($html) || array_is_list($html)) {
            return $errors + ['html' => 'A saját HTML-t nyelvenként kell megadni: {"hu": "<!DOCTYPE html>…"}.'];
        }

        if (self::isHtml($data) && is_array($data['blocks'] ?? null) && $data['blocks'] !== []) {
            $errors['html'] = 'Egy oldal vagy blokkokból, vagy saját HTML-ből áll – a kettő együtt nem lehet. Saját HTML-nél a blocks legyen üres lista.';
        }

        foreach ($html as $locale => $value) {
            $key = "html.{$locale}";

            if (! Site::isLocale((string) $locale)) {
                $errors[$key] = 'Ismeretlen nyelv: „'.$locale.'”. Lehetséges: '.implode(', ', Site::locales()).'.';

                continue;
            }
            if ($value === null) {
                continue;
            }
            if (! is_string($value)) {
                $errors[$key] = 'A HTML-t szövegként kell megadni.';

                continue;
            }
            if (strlen($value) > self::MAX_BYTES) {
                $errors[$key] = 'A HTML túl nagy: '.round(strlen($value) / 1000).' KB (legfeljebb '.(self::MAX_BYTES / 1000).' KB). Rajz helyett használj képet a médiatárból, vagy rövidíts.';

                continue;
            }
            if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                $errors[$key] = 'A HTML érvénytelen karaktert tartalmaz (UTF-8 kódolás kell).';

                continue;
            }

            $problems = self::resourceProblems($value);
            if ($problems !== []) {
                $errors[$key] = implode(' ', $problems);
            }
        }

        return $errors;
    }

    /**
     * Ami hiányzik ahhoz, hogy a saját HTML-es landing az adott nyelven megjelenhessen.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function missing(array $data, string $locale): array
    {
        $html = $data['html'][$locale] ?? null;

        return is_string($html) && trim($html) !== ''
            ? []
            : ["html.{$locale}" => 'Hiányzik az oldal HTML-je ('.config("site.locales.{$locale}.hu_name", $locale).').'];
    }

    /**
     * A keretben futó dokumentum: a HTML változatlanul, a <head> elejére illesztve
     * a noindex jelzés és a kis „mbh” híd (submit, track).
     */
    public static function frameDocument(string $html, string $locale, bool $preview): string
    {
        $config = json_encode([
            'parent' => self::appOrigin(),
            'locale' => $locale,
            'preview' => $preview,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        $inject = '<meta name="robots" content="noindex, nofollow"><script>'.str_replace('__CONFIG__', $config, self::BRIDGE).'</script>';

        foreach (['/<head\b[^>]*>/i', '/<html\b[^>]*>/i', '/<!doctype[^>]*>/i'] as $pattern) {
            if (preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE) === 1) {
                $position = $match[0][1] + strlen($match[0][0]);

                return substr($html, 0, $position).$inject.substr($html, $position);
            }
        }

        return $inject.$html;
    }

    /** A keretben futó dokumentum CSP-fejléce. */
    public static function contentSecurityPolicy(): string
    {
        $app = self::appOrigin();

        return implode('; ', [
            "default-src 'none'",
            "script-src 'unsafe-inline'",
            "style-src 'unsafe-inline' {$app}",
            "img-src {$app} data: blob:",
            "font-src {$app} data:",
            "media-src {$app}",
            "connect-src 'none'",
            "form-action 'none'",
            "base-uri 'none'",
            "object-src 'none'",
            "frame-src 'none'",
            "worker-src 'none'",
            "manifest-src 'none'",
            "frame-ancestors {$app}",
            'sandbox '.self::SANDBOX,
        ]);
    }

    /** Rövid változat-azonosító a keret webcíméhez (gyorsítótár-frissítés). */
    public static function version(string $html): string
    {
        return substr(hash('sha256', $html), 0, 16);
    }

    public static function appOrigin(): string
    {
        $url = parse_url((string) config('app.url'));
        $port = isset($url['port']) ? ':'.$url['port'] : '';

        return ($url['scheme'] ?? 'https').'://'.($url['host'] ?? 'localhost').$port;
    }

    /**
     * Külső források, amelyeket a keret letiltana – inkább mentéskor szólunk, érthetően.
     *
     * @return list<string>
     */
    private static function resourceProblems(string $html): array
    {
        $problems = [];
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (preg_match('/fonts\.(googleapis|gstatic)\.com/i', $html) === 1) {
            $problems[] = 'A Google Fonts nem tölthető be (adatvédelmi okból és a keret miatt sem): használd a saját betűkészletet (lásd szabalyok → html.betuk), vagy rendszerbetűt (system-ui).';
        }

        if (preg_match('/<script\b[^>]*\bsrc\s*=/i', $html) === 1) {
            $problems[] = 'Külön fájlból betöltött szkript (<script src>) nem lehet: a szkriptet írd az oldalba.';
        }

        if (preg_match('/<(iframe|embed|object|frame)\b/i', $html, $match) === 1) {
            $problems[] = 'Beágyazott külső tartalom (<'.strtolower($match[1]).'>) nem lehet az oldalon.';
        }

        if (preg_match('/<form\b[^>]*\baction\s*=\s*["\']?\s*(https?:)?\/\//i', $html) === 1) {
            $problems[] = 'Az űrlap ne küldjön máshova: az adatokat a mbh.submit({...}) hívással add át.';
        }

        // Képek, stíluslapok, betűk, médiák: csak a saját domainről (médiatár) vagy data: URI.
        $external = [];
        if (preg_match_all('/<(?:img|source|link|video|audio|track|input)\b[^>]*>/i', $html, $tags) > 0) {
            foreach ($tags[0] as $tag) {
                if (preg_match_all('/\b(?:src|href|srcset|poster)\s*=\s*["\']?\s*([^"\'>]+)/i', $tag, $attributes) > 0) {
                    foreach ($attributes[1] as $value) {
                        foreach (preg_split('/\s*,\s*/', $value) as $candidate) {
                            $url = strtok(trim($candidate), ' ');
                            if (is_string($url) && self::isExternal($url, $host)) {
                                $external[] = $url;
                            }
                        }
                    }
                }
            }
        }
        if (preg_match_all('/(?:url\(\s*["\']?|@import\s+["\'])\s*((?:https?:)?\/\/[^"\')\s]+)/i', $html, $urls) > 0) {
            foreach ($urls[1] as $url) {
                if (self::isExternal($url, $host)) {
                    $external[] = $url;
                }
            }
        }

        $external = array_values(array_unique($external));
        if ($external !== [] && $problems === []) {
            $shown = implode(', ', array_slice($external, 0, 3)).(count($external) > 3 ? ' (és még '.(count($external) - 3).')' : '');
            $problems[] = "Külső kép, stílus vagy betű nem töltődik be a keretben: {$shown}. A képeket töltsd fel a médiatárba (kep_feltoltes), és a kepek_listaja által adott címet használd.";
        }

        return $problems;
    }

    private static function isExternal(string $url, ?string $host): bool
    {
        if (preg_match('/^(https?:)?\/\//i', $url) !== 1) {
            return false;
        }

        return parse_url(str_starts_with($url, '//') ? 'https:'.$url : $url, PHP_URL_HOST) !== $host;
    }

    /**
     * @return array<string, string>
     */
    private static function emailErrors(mixed $email): array
    {
        if ($email === null) {
            return [];
        }
        if (! is_array($email) || array_is_list($email)) {
            return ['email' => 'A köszönőlevél szövegeit nyelvenként kell megadni: {"hu": {"subject": "...", "body": "..."}}.'];
        }

        $errors = [];
        foreach ($email as $locale => $texts) {
            if (! Site::isLocale((string) $locale)) {
                $errors["email.{$locale}"] = 'Ismeretlen nyelv: „'.$locale.'”.';

                continue;
            }
            if ($texts === null) {
                continue;
            }
            if (! is_array($texts) || array_diff(array_keys($texts), array_keys(self::EMAIL_FIELDS)) !== []) {
                $errors["email.{$locale}"] = 'A levél mezői: tárgy (subject), szöveg (body), és a programterv levelének tárgya (plan_subject) és szövege (plan_body).';

                continue;
            }
            foreach (self::EMAIL_FIELDS as $field => $max) {
                $value = $texts[$field] ?? null;
                if ($value !== null && (! is_string($value) || mb_strlen($value) > $max)) {
                    $errors["email.{$locale}.{$field}"] = "Legfeljebb {$max} karakteres szöveg lehet.";
                }
            }
        }

        return $errors;
    }

    /**
     * A keretben futó oldal hídja: window.mbh.submit(adatok) → Promise, window.mbh.track(esemény).
     * Csak a befoglaló oldallal beszél (postMessage); a választ is csak tőle fogadja el.
     */
    private const BRIDGE = <<<'JS'
(function(){var c=__CONFIG__,n=0,w={};
function send(t,p){return new Promise(function(ok,fail){var id=++n;w[id]=[ok,fail];try{parent.postMessage({mbh:1,id:id,type:t,payload:JSON.parse(JSON.stringify(p||{}))},c.parent)}catch(e){delete w[id];fail({ok:false,message:'Az adatok nem küldhetők el.',errors:{}})}})}
addEventListener('message',function(e){if(e.source!==parent)return;var d=e.data;if(!d||d.mbh!==1||!w[d.id])return;var h=w[d.id];delete w[d.id];(d.ok?h[0]:h[1])(d)});
window.mbh={locale:c.locale,preview:c.preview,submit:function(p){return send('submit',p)},track:function(ev,v){try{parent.postMessage({mbh:1,type:'track',event:String(ev),value:v==null?null:String(v).slice(0,100)},c.parent)}catch(e){}}};})();
JS;
}
