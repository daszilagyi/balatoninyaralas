<?php

namespace App\Mcp\Tools;

use App\Catalog\CatalogType;
use App\Landing\BlockRegistry;
use App\Landing\LandingSchema;
use App\Landing\Theme;
use App\Models\User;
use App\Support\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * A landing teljes sémája és a munka szabályai – a blokkosztályokból generálva,
 * így nem csúszhat el a valódi validációtól.
 */
#[Name('szabalyok')]
#[Description('A landingek teljes szerkezete (blokkok, mezők, hosszkorlátok, színpaletták, nyelvek), a hangnem, a tiltások és a munkamenet szabályai. Minden landing létrehozása vagy módosítása előtt olvasd el.')]
#[IsReadOnly]
class Szabalyok extends McpTool
{
    public const SCHEMA_VERSION = 1;

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, User $user): Response
    {
        return Response::json([
            'sema_verzio' => self::SCHEMA_VERSION,
            'munkamenet' => [
                'Minden mentés munkapéldányba kerül; az élő oldal csak publikáláskor változik.',
                'Mentés után add meg a felhasználónak a magyar előnézeti linket, és mondd el emberi nyelven, mi változott.',
                'Publikálni (publikalas) csak akkor szabad, ha a felhasználó kifejezetten kéri („mehet”, „publikáld”).',
                'Törlés nincs: levenni az archivalas eszközzel lehet; minden korábbi változat visszaállítható (verziok_lista, visszaallitas).',
                'Ha valamit a blokkok nem tudnak, ne kerülőúton oldd meg: rögzítsd fejlesztési kérésként.',
                'A válaszaidban ne használj technikai zsargont (JSON, slug, blokk-kulcs); azt mondd el, mi látszik az oldalon.',
            ],
            'szerkezet' => [
                'title' => 'Az oldal címe nyelvenként: {"hu": "...", "en": "..."} (böngészőfül, keresőtalálat).',
                'slug' => 'Webcím nyelvenként (ékezet nélkül, kötőjellel); ha nincs megadva, a címből készül. Teljes cím: /'.Site::section('offer', 'hu').'/{slug}, /en/'.Site::section('offer', 'en').'/{slug}.',
                'meta_description' => 'Rövid leírás a keresőknek nyelvenként (legfeljebb 160 karakter).',
                'brand' => 'Márka / adatkezelő kulcsa: '.implode(', ', array_keys(config('site.brands'))).'.',
                'blocks' => 'Blokkok listája sorrendben, legfeljebb '.LandingSchema::MAX_BLOCKS.'. Egy blokk: {"type": "...", "data": {nyelvfüggetlen beállítások}, "text": {"hu": {mezők}, "en": {mezők}}}.',
                'theme' => ['preset' => Theme::presets(), 'accent' => 'Saját kiemelőszín #RRGGBB alakban (nem kötelező); csak akkor fogadható el, ha a fehér felirat jól olvasható rajta (kontraszt ≥ 4,5).'],
                'settings' => [
                    'noindex' => 'true: rejtve a keresők elől (kampányoldalnál alapértelmezett).',
                    'language_switcher' => 'Nyelvváltó megjelenítése (alapból true).',
                    'lead_recipients' => 'Kik kapjanak e-mailt az új kitöltésekről (legfeljebb '.LandingSchema::MAX_LEAD_RECIPIENTS.' cím); ha nincs megadva, a márka alapértelmezett címzettjei.',
                ],
            ],
            'nyelvek' => [
                'aktiv' => Site::locales(),
                'kotelezo' => Site::defaultLocale(),
                'szabaly' => 'Nincs nyelvi visszaesés: egy nyelven csak akkor jelenik meg az oldal, ha minden blokk minden kötelező mezője ki van töltve azon a nyelven (a képek leírása is). Félig lefordított oldal nem lehet.',
            ],
            'mezotipusok' => [
                'text' => 'Egysoros sima szöveg, HTML nélkül.',
                'textarea' => 'Többsoros sima szöveg; a sortörés megmarad.',
                'rich' => 'Szűk formázás: <strong>, <em>, <br>, és <a href="https://..."> link az engedélyezett oldalakra; más HTML nem fogadható el.',
                'list' => 'Elemek listája; min_items / max_items korláttal.',
                'choice' => 'Az options-ben felsorolt értékek egyike.',
                'link' => 'Gomb célja: oldalon belüli horgony (#blokktípus, pl. #quiz, #form, #offer) vagy https-cím ezekre az oldalakra: '.implode(', ', config('site.allowed_link_hosts')).'.',
                'toggle' => 'true vagy false.',
                'key' => 'Gépi azonosító (pl. utazok, kisgyerek_0_6): kisbetű, szám, aláhúzás. Publikálás után ne változtasd, mert a válaszok ezzel tárolódnak.',
                'number' => 'Egész szám a min és max között.',
                'keys' => 'Gépi kulcsok listája (pl. kvízválaszok vagy katalógustételek kulcsai), pl. ["kisgyerek", "iskolas"].',
                'choices' => 'Több érték az options-ben felsoroltak közül, listaként (pl. ["kisgyerek", "par"]).',
                'image' => 'Kép azonosítója a médiatárból (szám, kep_id). Meglévő képek: kepek_listaja; új kép webcímről: kep_feltoltes; a felhasználó saját gépéről vagy telefonjáról: kep_feltolto_link. A kép leírását (alt szöveg) a képnél kell megadni a landing minden nyelvén (kep_feltoltes / kep_modositas), különben az a nyelv nem teljes.',
            ],
            'blokkok' => array_map(fn (string $block) => $block::describe(), BlockRegistry::all()),
            'katalogus' => [
                'leiras' => 'Szállástípusok és programok, amelyekre a landingek ajánlata és a nyaralásterv épül. Tétel: {kulcs, tipus, data: {nyelvfüggetlen mezők}, text: {nyelv: {szövegek}}, aktiv, forras, ellenorizve}. Eszközök: katalogus_lista, katalogus_mentes, katalogus_jovahagyas; verziók: verziok_lista katalogus_kulcs-csal.',
                'szabalyok' => [
                    'A kulcs stabil gépi azonosító (pl. beachview, tihanyi_apatsag); később ne változtasd, mert a szabályok erre hivatkoznak.',
                    'A látogató csak az aktív és jóváhagyott tételeket látja; az általad gyűjtött adat a felhasználó jóváhagyásáig rejtve marad.',
                    'Árat, kedvezményt, nyitvatartást, menetrendet ne találj ki; ha a webről gyűjtöd, add meg a forrást és az ellenőrzés napját.',
                    'Nincs nyelvi visszaesés: egy tétel csak azokon a nyelveken használható, ahol a kötelező szövegei megvannak.',
                ],
                'tipusok' => array_map(fn (CatalogType $type) => $type->describe(), CatalogType::cases()),
            ],
            'kvizek' => 'A kvíz kérdés- és válaszkulcsai a data.steps alatt vannak; a nyelvenkénti szövegek a text.{nyelv}.steps alatt ugyanabban a sorrendben, ugyanannyi elemmel. Kvízhez mindig kell egy Lead-űrlap (form) blokk is, mert az küldi el a válaszokat.',
            'hangnem' => [
                'Tegező, barátságos, rövid mondatok; a látogató előnye az első.',
                'Felépítés: fájdalompont → ígéret → kvíz → lead → ajánlat.',
            ],
            'tiltasok' => [
                'Nem ígérhetsz olyan árat, kedvezményt, határidőt vagy szolgáltatást, amit a felhasználó nem adott meg.',
                'Nincs kitalált vélemény, értékelés, díj vagy statisztika.',
                'Nincs nyers HTML, szkript, stílus, külső kép- vagy betűtípus-cím.',
                'Személyes adatot (leadek nevét, e-mail-címét) nem kérhetsz le és nem írhatsz az oldalra.',
            ],
        ]);
    }
}
