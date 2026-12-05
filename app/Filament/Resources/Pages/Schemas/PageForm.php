<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Models\Page;
use App\Support\Site;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Az űrlap mindig a munkapéldányt (draft) szerkeszti; az élő oldal csak
 * „Publikálás” után változik.
 */
class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make('Nyelvek')
                    ->tabs(array_map(fn (string $locale) => self::localeTab($locale), Site::locales()))
                    ->persistTabInQueryString(),

                Section::make('Beállítások')
                    ->schema([
                        Toggle::make('is_home')
                            ->label('Ez a főoldal')
                            ->helperText('A főoldal a nyelv gyökerén él (/, /en), slug nélkül. Egyszerre egy főoldal lehet.')
                            ->live(),
                    ]),
            ]);
    }

    private static function localeTab(string $locale): Tab
    {
        $isDefault = $locale === Site::defaultLocale();

        return Tab::make(config("site.locales.{$locale}.tab"))
            ->key("locale-{$locale}")
            ->schema([
                Text::make(fn (?Page $record) => self::localeStatus($record, $locale))
                    ->color('gray'),

                TextInput::make("title.{$locale}")
                    ->label('Cím')
                    ->maxLength(Page::maxLengths()['title'])
                    ->helperText($isDefault ? 'A magyar változat kötelező a publikáláshoz.' : 'Ha a nyelv nincs teljesen kitöltve, ezen a nyelven nem jelenik meg az oldal.')
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($locale) {
                        if (blank($get("slug.{$locale}")) && filled($state)) {
                            $set("slug.{$locale}", Str::slug($state, '-', $locale));
                        }
                    }),

                TextInput::make("slug.{$locale}")
                    ->label('URL-cím (slug)')
                    ->prefix(rtrim(Site::url($locale), '/').'/')
                    ->maxLength(Page::maxLengths()['slug'])
                    ->helperText('A címből készül, átírható. Publikált oldalnál a régi cím 301-gyel átirányít az újra.')
                    ->hidden(fn (Get $get) => (bool) $get('is_home')),

                RichEditor::make("body.{$locale}")
                    ->label('Tartalom')
                    ->toolbarButtons([
                        ['bold', 'italic', 'link'],
                        ['h2', 'h3', 'h4'],
                        ['blockquote', 'bulletList', 'orderedList'],
                        ['undo', 'redo'],
                    ])
                    ->fileAttachments(false),

                Textarea::make("meta_description.{$locale}")
                    ->label('Meta leírás')
                    ->helperText('Keresőtalálatban megjelenő leírás, kb. 150 karakter. Üresen a tartalom elejéből készül.')
                    ->rows(2)
                    ->maxLength(Page::maxLengths()['meta_description']),
            ]);
    }

    private static function localeStatus(?Page $record, string $locale): string
    {
        if (! $record?->exists) {
            return 'Még nincs mentve.';
        }

        $live = $record->isLiveIn($locale) ? 'Élőben látható ezen a nyelven.' : 'Ezen a nyelven nem látható élőben.';

        if (! $record->hasUnpublishedChanges()) {
            return $live;
        }

        $missing = Page::missingFields($record->workingCopy(), $locale);
        $draft = $missing === []
            ? 'A munkapéldány teljes, publikáláskor kikerül.'
            : 'A munkapéldányból hiányzik: '.implode(', ', array_map(fn ($f) => match ($f) {
                'title' => 'cím', 'slug' => 'slug', 'body' => 'tartalom', default => $f,
            }, $missing)).'.';

        return "{$live} {$draft}";
    }
}
