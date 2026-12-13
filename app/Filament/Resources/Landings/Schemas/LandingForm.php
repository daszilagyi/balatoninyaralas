<?php

namespace App\Filament\Resources\Landings\Schemas;

use App\Filament\Resources\Images\ImageResource;
use App\Landing\BlockRegistry;
use App\Landing\Blocks\Block;
use App\Landing\Field;
use App\Landing\HtmlLanding;
use App\Landing\LandingSchema;
use App\Landing\Theme;
use App\Models\Image;
use App\Models\Landing;
use App\Support\Site;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Landing-szerkesztő: a mezők a blokkosztályok sémájából generálódnak (nincs kézzel
 * karbantartott másolat). Nyers HTML-mező nincs; az űrlap mindig a munkapéldányt írja.
 */
class LandingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make('Nyelvek')
                    ->tabs(array_map(fn (string $locale) => self::localeTab($locale), Site::locales()))
                    ->persistTabInQueryString(),

                Section::make('Saját HTML')
                    ->schema([
                        Text::make('Ez az oldal saját HTML-ből áll, amelyet Claude készített; lezárt keretben fut. A tartalmát Claude-dal lehet módosítani („írd át a 2. kérdést…”), itt csak a címet, a webcímet és a beállításokat.')
                            ->color('gray'),
                    ])
                    ->visible(fn (?Landing $record) => $record !== null && HtmlLanding::isHtml($record->workingCopy())),

                Section::make('Blokkok')
                    ->hidden(fn (?Landing $record) => $record !== null && HtmlLanding::isHtml($record->workingCopy()))
                    ->description('Az oldal szakaszai fentről lefelé. Minden blokk szövegét nyelvenként kell kitölteni; a hiányos nyelv nem jelenik meg.')
                    ->schema([
                        Builder::make('blocks')
                            ->hiddenLabel()
                            ->blocks(array_map(fn (string $class) => self::builderBlock($class), array_values(BlockRegistry::all())))
                            ->blockNumbers()
                            ->collapsible()
                            ->blockPickerColumns(2)
                            ->maxItems(LandingSchema::MAX_BLOCKS)
                            ->addActionLabel('Blokk hozzáadása'),
                    ]),

                Section::make('Arculat és beállítások')
                    ->columns(2)
                    ->schema([
                        Select::make('brand')
                            ->label('Márka / adatkezelő')
                            ->options(collect(config('site.brands'))->map(fn (array $brand) => $brand['name'])->all())
                            ->default(config('site.default_brand'))
                            ->selectablePlaceholder(false),
                        Select::make('theme.preset')
                            ->label('Színpaletta')
                            ->options(Theme::presets())
                            ->default(Theme::DEFAULT_PRESET)
                            ->selectablePlaceholder(false),
                        ColorPicker::make('theme.accent')
                            ->label('Saját kiemelőszín (nem kötelező)')
                            ->hex()
                            ->helperText('Gombok és kiemelések színe. Csak olyan szín fogadható el, amelyen a fehér felirat jól olvasható.'),
                        Toggle::make('settings.noindex')
                            ->label('Rejtve a keresők elől (noindex)')
                            ->helperText('Kampányoldalnál ajánlott.')
                            ->default(LandingSchema::SETTINGS['noindex']),
                        Toggle::make('settings.language_switcher')
                            ->label('Nyelvváltó megjelenítése')
                            ->default(LandingSchema::SETTINGS['language_switcher']),
                        Toggle::make('settings.plan_pdf')
                            ->label('Programterv küldése PDF-ben')
                            ->helperText('Csak olyan oldalnál működik, amely tervet állít össze (pl. nyaralástervező).')
                            ->default(LandingSchema::SETTINGS['plan_pdf'])
                            ->live()
                            ->columnSpanFull(),
                        Select::make('settings.plan_pdf_delay')
                            ->label('Mennyi idővel a kitöltés után?')
                            ->options(fn (?int $state) => self::delays($state))
                            ->placeholder('Azonnal')
                            ->visible(fn (Get $get) => (bool) $get('settings.plan_pdf')),
                        TimePicker::make('settings.plan_pdf_time')
                            ->label('Napszak (nem kötelező)')
                            ->seconds(false)
                            ->format('H:i')
                            ->helperText('Ha megadod, a várakozás utáni első ilyen időpontban megy ki, pl. 09:00.')
                            ->visible(fn (Get $get) => (bool) $get('settings.plan_pdf')),
                        Toggle::make('settings.plan_newsletter')
                            ->label('A terv levelét a MailerLite küldi')
                            ->helperText('Csak akkor kapcsold be, ha a MailerLite-ban él az automatizmus. Aki nem járult hozzá a marketinghez, annak továbbra is a weboldal küldi, csatolt PDF-fel.')
                            ->default(LandingSchema::SETTINGS['plan_newsletter'])
                            ->visible(fn (Get $get) => (bool) $get('settings.plan_pdf'))
                            ->columnSpanFull(),
                        TagsInput::make('settings.lead_recipients')
                            ->label('Lead-értesítés címzettjei')
                            ->placeholder('nev@pelda.hu')
                            ->splitKeys(['Enter', ',', ' '])
                            ->nestedRecursiveRules(['email'])
                            ->helperText('Ők kapnak e-mailt minden új kitöltésről. Ha üres, a márka alapértelmezett címzettjei.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * A választható késleltetések percben; a promptból beállított egyedi érték is látszik.
     *
     * @return array<int, string>
     */
    private static function delays(?int $current): array
    {
        $delays = [30 => '30 perc', 60 => '1 óra', 180 => '3 óra', 1440 => '1 nap', 2880 => '2 nap', 4320 => '3 nap', 10080 => '1 hét'];

        return $current === null || $current === 0 ? $delays : $delays + [$current => "{$current} perc"];
    }

    private static function localeTab(string $locale): Tab
    {
        $isDefault = $locale === Site::defaultLocale();

        return Tab::make(config("site.locales.{$locale}.tab"))
            ->key("locale-{$locale}")
            ->schema([
                Text::make(fn (?Landing $record) => self::localeStatus($record, $locale))
                    ->color('gray'),

                TextInput::make("title.{$locale}")
                    ->label('Az oldal címe')
                    ->maxLength(Landing::maxLengths()['title'])
                    ->helperText($isDefault ? 'A böngészőfülön és a keresőben látszik. A magyar változat kötelező a publikáláshoz.' : 'Ha a nyelv nincs teljesen kitöltve (a blokkokban sem), ezen a nyelven nem jelenik meg az oldal.')
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($locale) {
                        if (blank($get("slug.{$locale}")) && filled($state)) {
                            $set("slug.{$locale}", Str::slug($state, '-', $locale));
                        }
                    }),

                TextInput::make("slug.{$locale}")
                    ->label('Webcím')
                    ->prefix(Site::url($locale, Site::section('offer', $locale)).'/')
                    ->maxLength(Landing::maxLengths()['slug'])
                    ->helperText('A címből készül, átírható. Publikált oldalnál a régi cím 301-gyel átirányít az újra.'),

                Textarea::make("meta_description.{$locale}")
                    ->label('Leírás a keresőnek és a megosztásnak')
                    ->helperText('Kb. 150 karakter. Üresen a nyitókép alcíméből készül.')
                    ->rows(2)
                    ->maxLength(Landing::maxLengths()['meta_description']),
            ]);
    }

    /**
     * @param  class-string<Block>  $class
     */
    private static function builderBlock(string $class): Builder\Block
    {
        $schema = [];

        foreach ($class::dataFields() as $name => $field) {
            $schema[] = self::component($field, "data.{$name}");
        }

        $schema[] = Tabs::make('Szövegek')->tabs(array_map(
            fn (string $locale) => Tab::make(config("site.locales.{$locale}.tab"))
                ->key("{$class::type()}-{$locale}")
                ->schema(array_map(
                    fn (string $name, Field $field) => self::component($field, "text.{$locale}.{$name}"),
                    array_keys($class::textFields()),
                    $class::textFields(),
                )),
            Site::locales(),
        ));

        return Builder\Block::make($class::type())
            ->label($class::label())
            ->schema($schema);
    }

    private static function component(Field $field, string $name): FormField
    {
        $component = match ($field->type) {
            Field::Text => TextInput::make($name)->maxLength($field->max),
            Field::Textarea => Textarea::make($name)->rows(3)->maxLength($field->max),
            Field::Rich => RichEditor::make($name)
                ->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])
                ->fileAttachments(false)
                ->helperText('Félkövér, dőlt és https-link használható; üres sor = új bekezdés.'),
            Field::List => Repeater::make($name)
                ->schema(array_map(
                    fn (string $itemName, Field $itemField) => self::component($itemField, $itemName),
                    array_keys($field->item),
                    $field->item,
                ))
                ->defaultItems(0)
                ->maxItems($field->maxItems)
                ->collapsible()
                ->addActionLabel('Elem hozzáadása')
                ->helperText($field->minItems > 0 ? "Legalább {$field->minItems}, legfeljebb {$field->maxItems} elem." : "Legfeljebb {$field->maxItems} elem."),
            Field::Choice => Select::make($name)
                ->options(array_combine($field->options, $field->options))
                ->default($field->default),
            Field::Choices => Select::make($name)
                ->multiple()
                ->options(array_combine($field->options, $field->options)),
            Field::Keys => TagsInput::make($name)
                ->helperText('Gépi kulcsok (kisbetű, szám, aláhúzás), pl. kvízválaszok vagy katalógustételek kulcsai.'),
            Field::Link => TextInput::make($name)
                ->helperText('Oldalon belüli blokk (pl. #offer, #faq), vagy https-cím ezekre az oldalakra: '.implode(', ', config('site.allowed_link_hosts')).'.'),
            Field::Toggle => Toggle::make($name)->default($field->default),
            Field::Key => TextInput::make($name)
                ->maxLength($field->max)
                ->helperText('Gépi azonosító (pl. utazok, kisgyerek): kisbetű, szám, aláhúzás. Publikálás után ne változtasd, mert a válaszok ezzel tárolódnak.'),
            Field::Number => TextInput::make($name)
                ->integer()
                ->minValue($field->minItems)
                ->maxValue($field->max),
            Field::Image => Select::make($name)
                ->options(fn () => Image::query()->latest()->pluck('title', 'id')->all())
                ->searchable()
                ->getOptionLabelUsing(fn (mixed $value) => Image::query()->find($value)?->title)
                ->helperText(new HtmlString('Kép a médiatárból. Új képet a <a href="'.e(ImageResource::getUrl('create')).'" target="_blank" class="underline">Képek</a> menüben tölthetsz fel.')),
        };

        return $component
            ->label($field->label)
            ->markAsRequired($field->required);
    }

    private static function localeStatus(?Landing $record, string $locale): string
    {
        if (! $record?->exists) {
            return 'Még nincs mentve.';
        }

        $live = $record->isLiveIn($locale) ? 'Élőben látható ezen a nyelven.' : 'Ezen a nyelven nem látható élőben.';

        $missing = Landing::missingMessages($record->workingCopy(), $locale);
        if ($missing === []) {
            return $live.($record->hasUnpublishedChanges() ? ' A munkapéldány teljes, publikáláskor kikerül.' : '');
        }

        $shown = array_slice(array_values($missing), 0, 5);
        $more = count($missing) > 5 ? ' (és még '.(count($missing) - 5).')' : '';

        return "{$live} A munkapéldányból hiányzik: ".implode(' · ', $shown).$more;
    }
}
