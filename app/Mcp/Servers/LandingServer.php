<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Archivalas;
use App\Mcp\Tools\FejlesztesiKeres;
use App\Mcp\Tools\FejlesztesiKeresek;
use App\Mcp\Tools\ForditasMentes;
use App\Mcp\Tools\HtmlModositas;
use App\Mcp\Tools\KampanyOsszesito;
use App\Mcp\Tools\KatalogusJovahagyas;
use App\Mcp\Tools\KatalogusLista;
use App\Mcp\Tools\KatalogusMentes;
use App\Mcp\Tools\KepekListaja;
use App\Mcp\Tools\KepFeltoltes;
use App\Mcp\Tools\KepFeltoltoLink;
use App\Mcp\Tools\KepModositas;
use App\Mcp\Tools\LeadekLista;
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
5. Katalógus (szállástípusok, programok): katalogus_lista, katalogus_mentes, katalogus_jovahagyas. Az általad gyűjtött adat jóváhagyásra vár, amíg a felhasználó meg nem erősíti.
6. Ha a felhasználó egyedi kinézetű, interaktív oldalt kér (pl. tervező, kalkulátor), készíthetsz saját HTML-es landinget (szabalyok → html): lezárt keretben fut, az adatokat a mbh.submit() küldi. Kisebb javításhoz: html_modositas.
7. Eredmények: kampany_osszesito (kitöltések, szegmensek, válaszok – személyes adat nélkül). Ha a felhasználó egy landing kitöltőit kéri (név, e-mail, válaszok), pl. Excelben vagy elemzéshez: leadek_lista a bemásolt címmel („cim”); csak külön jogosultsággal működik. Ezekből az adatokból táblázatot és összesített elemzést készíts, nyilvános helyre (oldalra, landingre) ne tedd őket.
8. Amit a rendszer nem tud: a felhasználó jóváhagyásával fejlesztesi_keres; állapot: fejlesztesi_keresek.
9. Ha a mentés hibát ad, javítsd a megadott mezőket, és mentsd újra; a felhasználót csak akkor kérdezd, ha üzleti döntés kell.
TEXT)]
class LandingServer extends Server
{
    protected array $tools = [
        Szabalyok::class,
        TartalomLista::class,
        TartalomLekeres::class,
        TartalomMentes::class,
        HtmlModositas::class,
        ForditasMentes::class,
        VerziokLista::class,
        Visszaallitas::class,
        Publikalas::class,
        Archivalas::class,
        KepekListaja::class,
        KepFeltoltes::class,
        KepFeltoltoLink::class,
        KepModositas::class,
        KatalogusLista::class,
        KatalogusMentes::class,
        KatalogusJovahagyas::class,
        KampanyOsszesito::class,
        LeadekLista::class,
        FejlesztesiKeres::class,
        FejlesztesiKeresek::class,
    ];
}
