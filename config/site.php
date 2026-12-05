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
        'hu' => ['name' => 'Magyar', 'tab' => 'Magyar', 'hreflang' => 'hu'],
        'en' => ['name' => 'English', 'tab' => 'English', 'hreflang' => 'en'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Szekció-előtagok nyelvenként
    |--------------------------------------------------------------------------
    */

    'sections' => [
        'accommodation' => ['hu' => 'szallasok', 'en' => 'accommodation', 'de' => 'unterkuenfte'],
        'things_to_do' => ['hu' => 'programok', 'en' => 'things-to-do', 'de' => 'ausfluege'],
        'blog' => ['hu' => 'blog', 'en' => 'blog', 'de' => 'blog'],
        'enquiry' => ['hu' => 'ajanlatkeres', 'en' => 'enquiry', 'de' => 'anfrage'],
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
        'filament', 'up', 'sitemap.xml', 'robots.txt',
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
    |--------------------------------------------------------------------------
    | Statikus HTML
    |--------------------------------------------------------------------------
    */

    'static_path' => env('SITE_STATIC_PATH', public_path('static')),

];
