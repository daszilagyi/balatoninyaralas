<?php

namespace App\Mcp\Tools;

use App\Actions\StoreSubmission;
use App\Catalog\CatalogType;
use App\Landing\BlockRegistry;
use App\Landing\HtmlLanding;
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
                    'plan_pdf' => 'A vendég terve külön levélben, PDF-mellékletként (alap: false). Csak olyan saját HTML-es oldalnál működik, amely a beküldéskor a plan sorokat is átadja. Azonnali küldésnél ez a levél váltja a köszönőlevelet.',
                    'plan_newsletter' => 'true: a marketinghez hozzájárulóknak a terv levelét a MailerLite automatizmusa küldi, a PDF linkjével (alap: false). Csak akkor kapcsold be, ha a felhasználó megerősítette, hogy a MailerLite-ban él az automatizmus; különben a vendég nem kap levelet. A többieknek mindig a platform küldi, csatolt PDF-fel.',
                    'plan_pdf_delay' => 'A PDF küldése a kitöltés után ennyi perccel (0 = azonnal, 60 = 1 óra, 1440 = 1 nap; legfeljebb '.LandingSchema::MAX_PLAN_DELAY.'). Csak az ezután érkező kitöltésekre érvényes.',
                    'plan_pdf_time' => 'Napszak ÓÓ:PP alakban (pl. "09:00", magyar idő): a várakozás utáni első ilyen időpontban megy ki. Nem kötelező.',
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
            'html' => self::htmlRules(),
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
                'Blokkos landingen nincs nyers HTML, szkript vagy stílus; saját HTML csak a html mezőben, az ott leírt szabályokkal.',
                'Külső kép-, betűtípus-, szkript- vagy stíluscím sehol nem lehet (a képek a médiatárból jönnek).',
                'Személyes adatot (leadek nevét, e-mail-címét) nem kérhetsz le és nem írhatsz az oldalra.',
            ],
        ]);
    }

    /**
     * A saját HTML-es landing szabályai és a beküldés szerződése.
     *
     * @return array<string, mixed>
     */
    private static function htmlRules(): array
    {
        $brands = collect(config('site.brands'))->map(fn (array $brand) => array_filter([
            'nev' => $brand['name'] ?? null,
            'adatkezelo' => $brand['controller'] ?? null,
            'adatkezelesi_tajekoztato' => $brand['privacy_url'] ?? null,
        ]))->all();

        return [
            'mikor' => 'Ha a felhasználó egyedi kinézetű vagy interaktív oldalt kér (tervező, kalkulátor, több lépéses kvíz saját eredménnyel), amit a blokkok nem tudnak. Egyszerű kampányoldalhoz a blokkos landing jobb (gyorsabb, automatikusan fordítás- és mobilellenőrzött).',
            'szerkezet' => 'tartalom_mentes: {"title": {"hu": "..."}, "slug": {"hu": "..."}, "meta_description": {"hu": "..."}, "html": {"hu": "<!DOCTYPE html>…teljes oldal…"}, "email": {"hu": {"subject": "...", "body": "..."}}, "blocks": []}. Nyelvenként külön teljes HTML; egy nyelv csak akkor jelenik meg, ha van HTML-je. Legfeljebb '.(HtmlLanding::MAX_BYTES / 1000).' KB nyelvenként. Kisebb javítás: html_modositas (szövegcsere).',
            'futtatas' => 'Az oldal lezárt keretben fut a landing címén: a szkriptek és stílusok az oldalba írva működnek, de hálózatra nem küldhet (fetch, űrlap-action nem megy), a localStorage/sessionStorage és a sütik nem érhetők el (try/catch-csel kezeld), külső fájl nem töltődik be. Linkek: belső horgony (#...) működik; külső oldalt target="_blank" (új lap) vagy target="_top" nyisson.',
            'kuldes' => [
                'hivas' => 'window.mbh.submit({first_name, email, phone, party_size, arrival_date, message, callback, consent_privacy, consent_marketing, answers, segment, score, result_key, result_summary, plan}) → Promise. Siker: {ok: true}. Hiba: a Promise elutasítva {ok: false, message, errors: {mezo: [üzenet]}} – a message-et és a mezőhibákat mutasd meg a látogatónak.',
                'kotelezo' => 'email, és consent_privacy: true (a látogató maga pipálja be az adatkezelési hozzájárulást, a tájékoztató linkjével). A marketing-hozzájárulás (consent_marketing) külön, előre be nem pipált jelölőnégyzet.',
                'mezok' => [
                    'first_name' => 'Keresztnév (legfeljebb 100 karakter).',
                    'phone' => 'Telefonszám (számjegyek, szóköz, + ( ) / . -).',
                    'party_size' => 'Létszám, egész szám 1–30.',
                    'arrival_date' => 'Érkezés ÉÉÉÉ-HH-NN alakban, nem múltbeli.',
                    'message' => 'Üzenet, legfeljebb 2000 karakter.',
                    'callback' => 'true, ha visszahívást kér (akkor a telefonszámot is kérd).',
                    'answers' => 'A kvízválaszok: {"kulcs": "valasz"} vagy {"kulcs": ["valasz1", "valasz2"]}; kulcs: kisbetű, szám, aláhúzás; legfeljebb '.StoreSubmission::MAX_FREE_ANSWERS.' kérdés, kérdésenként legfeljebb '.StoreSubmission::MAX_FREE_VALUES.' válasz, válaszonként '.StoreSubmission::MAX_FREE_LENGTH.' karakter.',
                    'segment' => 'Szegmens a kampány-összesítőhöz (pl. "kisgyerek_foszezon"), legfeljebb 60 karakter.',
                    'score' => 'Lead-pontszám, egész szám.',
                    'result_key' => 'Az eredmény kulcsa (pl. az ajánlott szállás: "premium").',
                    'result_summary' => 'Egy mondatos eredmény a levélbe és az értesítőbe (pl. "Nektek a Premium mobilházat ajánljuk."), legfeljebb 500 karakter.',
                    'plan' => 'A terv sorai a köszönőlevélbe: szöveglista, legfeljebb '.StoreSubmission::MAX_PLAN_LINES.' sor, soronként '.StoreSubmission::MAX_PLAN_LINE.' karakter. Pontos alak, mert a PDF ebből készül: "1. nap – délelőtt: Érkezés; délután: Strand; este: Naplemente-séta". A program neve egyezzen a katalógusbeli névvel: a PDF onnan veszi a helyszínt, a távolságot és a leírást.',
                ],
                'utana' => 'A platform eltárolja a kitöltést, köszönőlevelet küld a látogatónak (email.{nyelv}.subject/body + result_summary + plan), és értesíti az értékesítést. Bekapcsolt settings.plan_pdf esetén a terv PDF-ben, időzítve megy (email.{nyelv}.plan_subject/plan_body; ha nincs, alapszöveg). Ha ugyanaz a vendég ugyanazokkal a válaszokkal egy napon belül újra küld (utólagos visszahívás, átírt terv), a meglévő kitöltés egészül ki, és az átírt terv újra kimegy. Az eredményt/tervet az oldal maga mutatja meg a sikeres küldés után.',
                'meres' => 'window.mbh.track("esemeny") – engedélyezett: '.implode(', ', HtmlLanding::TRACK_EVENTS).'. A "lead" eseményt a platform maga küldi sikeres beküldéskor.',
                'elonezet' => 'Az előnézeti linken a beküldés tesztként tárolódik, levél nem megy ki; window.mbh.preview ilyenkor true.',
            ],
            'kepek' => 'Csak a médiatár képei (kepek_listaja → a kép webcíme), vagy az oldalba írt SVG / data: kép. Külső képcím nem töltődik be.',
            'betuk' => self::fonts(),
            'markak' => $brands,
            'kotelezo_elemek' => [
                'Lábléc a márkanévvel, az adatkezelő nevével és az adatkezelési tájékoztató linkjével (target="_blank").',
                'Mobilon 375 px szélességben is vízszintes görgetés nélkül működjön; a gombok legalább 44 px magasak; billentyűzettel is használható legyen.',
                'Ne maradjon benne prototípus-szalag, teszt-felirat, admin-nézet vagy más, csak a fejlesztésnek szóló rész.',
            ],
        ];
    }

    /**
     * A saját tárhelyes betűkészlet (public/fonts/fonts.css), ha van.
     *
     * @return array<string, mixed>|string
     */
    private static function fonts(): array|string
    {
        $families = config('site.fonts', []);
        if ($families === []) {
            return 'Rendszerbetű: font-family: system-ui, sans-serif. Google Fonts és más külső betű nem tölthető be.';
        }

        return [
            'betoltes' => '<link rel="stylesheet" href="'.rtrim((string) config('app.url'), '/').'/fonts/fonts.css">',
            'csaladok' => $families,
            'megjegyzes' => 'Más betű (Google Fonts, külső cím) nem tölthető be; tartaléknak mindig add meg: system-ui, sans-serif.',
        ];
    }
}
