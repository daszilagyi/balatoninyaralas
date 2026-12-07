<?php

namespace App\Filament\Resources\Images\Schemas;

use App\Models\Image;
use App\Support\Site;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ImageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                SpatieMediaLibraryFileUpload::make('file')
                    ->label('Képfájl')
                    ->collection(Image::COLLECTION)
                    ->image()
                    ->acceptedFileTypes(Image::MIME_TYPES)
                    ->maxSize(Image::MAX_UPLOAD_KB)
                    ->required()
                    ->helperText('JPG, PNG vagy WebP, legfeljebb 10 MB. Húzd ide a fájlt. Fekvő, legalább 1600 px széles kép az ideális; a kisebb méretek automatikusan készülnek.'),
                TextInput::make('title')
                    ->label('Megnevezés (csak az adminban látszik)')
                    ->required()
                    ->maxLength(120)
                    ->placeholder('pl. Beachview mobilház – terasz'),
                Section::make('Képleírás (alt szöveg)')
                    ->description('Mit ábrázol a kép? Ezt olvassa fel a képernyőolvasó, és ez jelenik meg, ha a kép nem tölt be. A landing csak azokon a nyelveken jelenhet meg, amelyeken minden képének van leírása.')
                    ->schema(array_map(
                        fn (string $locale) => TextInput::make("alt.{$locale}")
                            ->label(Site::localeName($locale))
                            ->required($locale === Site::defaultLocale())
                            ->maxLength(200),
                        Site::locales(),
                    )),
            ]);
    }
}
