<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Archivalas;
use App\Mcp\Tools\ForditasMentes;
use App\Mcp\Tools\KepekListaja;
use App\Mcp\Tools\KepFeltoltes;
use App\Mcp\Tools\KepFeltoltoLink;
use App\Mcp\Tools\KepModositas;
use App\Mcp\Tools\Publikalas;
use App\Mcp\Tools\Szabalyok;
use App\Mcp\Tools\TartalomLekeres;
use App\Mcp\Tools\TartalomLista;
use App\Mcp\Tools\TartalomMentes;
use App\Mcp\Tools\VerziokLista;
use App\Mcp\Tools\Visszaallitas;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * A tulajdonos Claude-jának szerkesztőfelülete: landingek készítése, fordítása,
 * verziókezelése és publikálása promptból. Minden eszköz ugyanazokat az Actionöket
 * hívja, mint az admin.
 */
#[Name('mybalatonholiday')]
#[Version('1.0.0')]
#[Instructions(<<<'TEXT'
A mybalatonholiday.com kampányoldalainak (landingek) szerkesztője. A felhasználó nem informatikus: magyarul, technikai szavak nélkül beszélj vele, és azt mondd el, mi látszik az oldalon.
1. Mielőtt landinget készítesz vagy módosítasz, olvasd el a szabalyok eszközt, és pontosan az ott leírt szerkezetet használd.
2. Módosítás előtt kérd le a landinget (tartalom_lekeres). Minden mentés munkapéldányba kerül; utána add meg az előnézeti linket.
3. Publikálni (publikalas) vagy levenni (archivalas) csak a felhasználó kifejezett kérésére szabad.
4. Képek: kepek_listaja (meglévők), kep_feltoltes (webcímről), kep_feltolto_link (a felhasználó gépéről/telefonjáról); a chatbe csatolt kép nem jut el a weboldalra.
5. Ha a mentés hibát ad, javítsd a megadott mezőket, és mentsd újra; a felhasználót csak akkor kérdezd, ha üzleti döntés kell.
TEXT)]
class LandingServer extends Server
{
    protected array $tools = [
        Szabalyok::class,
        TartalomLista::class,
        TartalomLekeres::class,
        TartalomMentes::class,
        ForditasMentes::class,
        VerziokLista::class,
        Visszaallitas::class,
        Publikalas::class,
        Archivalas::class,
        KepekListaja::class,
        KepFeltoltes::class,
        KepFeltoltoLink::class,
        KepModositas::class,
    ];
}
