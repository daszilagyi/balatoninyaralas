<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nyelvek
    |--------------------------------------------------------------------------
    |
    | Az aktív nyelvek listája. Ez az egyetlen hely, ahol a nyelvek fel vannak
    | sorolva. Az első (alapértelmezett) nyelv előtag nélkül él az URL-ben.
    | Új nyelv (de, pl) bekapcsolása: új sor ide + lang/<nyelv>.json.
    |
    */

    'default_locale' => 'hu',

    'locales' => [
        // hu_name: a nyelv neve magyar mondatban (hibaüzenetekhez: „az angol szövegben”).
        'hu' => ['name' => 'Magyar', 'tab' => 'Magyar', 'hreflang' => 'hu', 'hu_name' => 'magyar'],
        'en' => ['name' => 'English', 'tab' => 'English', 'hreflang' => 'en', 'hu_name' => 'angol'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Szekció-előtagok nyelvenként
    |--------------------------------------------------------------------------
    */

    'sections' => [
        // Landingek / kampányoldalak: /ajanlat/{slug}, /en/offer/{slug}
        'offer' => ['hu' => 'ajanlat', 'en' => 'offer', 'de' => 'angebot'],
        // Személyre szabott ajánlatoldal tokennel (nem statikus, noindex)
        'your_offer' => ['hu' => 'ajanlatod', 'en' => 'your-offer', 'de' => 'ihr-angebot'],
        // Szállások, ha lesz külön oldaluk
        'accommodation' => ['hu' => 'szallasok', 'en' => 'accommodation', 'de' => 'unterkuenfte'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Foglalt slugok
    |--------------------------------------------------------------------------
    |
    | Ezek mellett a nyelvkódok és a szekció-előtagok is foglaltak
    | (App\Support\Site::reservedSlugs() fűzi össze őket).
    |
    */

    'reserved_slugs' => [
        // Tervezett, még nem aktív nyelvek kódjai – hogy később ne ütközzenek.
        'de', 'pl',
        'admin', 'mcp', 'oauth', 'storage', 'build', 'static', 'livewire',
        'filament', 'up', 'kuldes', 'elonezet', 'leiratkozas', 'kepfeltoltes', 'keret', 'keret-elonezet', 'mailerlite', 'programterv', 'login', 'sitemap.xml', 'robots.txt',
        'css', 'js', 'fonts', 'favicon.ico', 'index.php',
    ],

    /*
    |--------------------------------------------------------------------------
    | Indexelés
    |--------------------------------------------------------------------------
    |
    | Amíg false: noindex meta minden oldalon. A staging mindig false.
    |
    */

    'indexable' => (bool) env('SITE_INDEXABLE', false),

    /*
    |--------------------------------------------------------------------------
    | Admin-belépés
    |--------------------------------------------------------------------------
    |
    | Csak ezek az e-mail címek léphetnek be a /admin felületre (vesszővel
    | elválasztva az ADMIN_EMAILS env változóban).
    |
    */

    'admin_emails' => array_values(array_filter(array_map(
        fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

    /*
    | Fejlesztési kérések (fejlesztesi_keres) értesítési címei: DEVELOPER_EMAILS,
    | vesszővel elválasztva; ha üres, az admin-címek.
    */

    'developer_emails' => array_values(array_filter(array_map(
        fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('DEVELOPER_EMAILS', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Statikus HTML
    |--------------------------------------------------------------------------
    */

    'static_path' => env('SITE_STATIC_PATH', public_path('static')),

    /*
    |--------------------------------------------------------------------------
    | Márkák és adatkezelők
    |--------------------------------------------------------------------------
    |
    | Minden landing egy márkához tartozik: ez adja a láblécben az adatkezelő
    | nevét és az adatkezelési tájékoztató helyét, később a levelek feladóját.
    | Új márka = új sor ide (fejlesztői beállítás, a tulajdonos promptból választ).
    |
    */

    'default_brand' => 'pelso',

    'brands' => [
        'pelso' => [
            'name' => 'Pelso Camping',
            // Nyitott kérdés (CLAUDE.md 1.): az üzemeltető pontos cégadatai.
            'controller' => env('BRAND_PELSO_CONTROLLER'),
            'privacy_url' => env('BRAND_PELSO_PRIVACY_URL'),
            // A programterv PDF-ben: foglalási link és kapcsolat.
            'booking_url' => 'https://pelsocamping.hu/booking_new/',
            'contact_email' => 'info@pelsocamping.hu',
            // Alapértelmezett lead-címzettek (vesszővel); a landing settings.lead_recipients felülírja.
            'lead_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('BRAND_PELSO_LEAD_RECIPIENTS', ''))))),
            // Hírlevél (MailerLite): kulcs nélkül ki van kapcsolva. Beállítás: php artisan mailerlite:setup
            'mailerlite' => [
                'api_key' => env('BRAND_PELSO_MAILERLITE_API_KEY'),
                'group_id' => env('BRAND_PELSO_MAILERLITE_GROUP_ID'),
                'webhook_secret' => env('BRAND_PELSO_MAILERLITE_WEBHOOK_SECRET'),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Hozzájárulás-szövegek verziója
    |--------------------------------------------------------------------------
    |
    | A lead mellé ez kerül a hozzájárulás időpontjával együtt. Ha a lang-fájlokban
    | a hozzájárulás szövege érdemben változik, ezt a dátumot is át kell írni.
    |
    */

    'consent_version' => '2026-12-07',

    /*
    |--------------------------------------------------------------------------
    | Lead-beküldés korlátai (IP-címet nem tárolunk; a számláló csak a gyorsítótárban él)
    |--------------------------------------------------------------------------
    */

    'submission_limits' => ['per_minute' => 5, 'per_hour' => 30],

    /*
    |--------------------------------------------------------------------------
    | Külső linkek engedélylistája
    |--------------------------------------------------------------------------
    |
    | Landing-gombok csak ezekre a domainekre (és aldomainjeikre) mutathatnak.
    |
    */

    'allowed_link_hosts' => [
        'mybalatonholiday.com',
        'pelsocamping.hu',
    ],

    /*
    | Saját tárhelyes betűcsaládok (public/fonts/fonts.css) a saját HTML-es landingekhez.
    | Üres: rendszerbetű. Külső betű (Google Fonts) nem tölthető be.
    */

    'fonts' => [],
];
