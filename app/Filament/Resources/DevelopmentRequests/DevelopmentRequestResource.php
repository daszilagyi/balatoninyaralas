<?php

namespace App\Filament\Resources\DevelopmentRequests;

use App\Enums\DevelopmentRequestStatus;
use App\Filament\Resources\DevelopmentRequests\Pages\EditDevelopmentRequest;
use App\Filament\Resources\DevelopmentRequests\Pages\ListDevelopmentRequests;
use App\Models\DevelopmentRequest;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Fejlesztési kérések (Claude rögzíti a tulajdonos nevében): áttekintés, állapot és
 * válasz – a válasz a tulajdonos Claude-jához is visszajut (fejlesztesi_keresek).
 * Létrehozni csak Claude-on keresztül lehet.
 */
class DevelopmentRequestResource extends Resource
{
    protected static ?string $model = DevelopmentRequest::class;

    protected static ?string $slug = 'fejlesztesi-keresek';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static ?string $modelLabel = 'fejlesztési kérés';

    protected static ?string $pluralModelLabel = 'fejlesztési kérések';

    protected static ?string $navigationLabel = 'Fejlesztési kérések';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('A kérés')
                    ->schema([
                        TextEntry::make('title')->label('Cím'),
                        TextEntry::make('description')->label('Leírás')->prose(),
                        TextEntry::make('landing.id')
                            ->label('Landing')
                            ->state(fn (DevelopmentRequest $record) => $record->landing?->adminTitle() ?? '–'),
                        TextEntry::make('user.name')->label('Kérte')->placeholder('–'),
                        TextEntry::make('created_at')->label('Beérkezett')->dateTime('Y. m. d. H:i'),
                    ]),
                Section::make('Feldolgozás')
                    ->schema([
                        Select::make('status')
                            ->label('Állapot')
                            ->options(DevelopmentRequestStatus::class)
                            ->required(),
                        Textarea::make('response')
                            ->label('Válasz a tulajdonosnak')
                            ->helperText('Ezt a tulajdonos Claude-ja látja, ha rákérdez a kérés állapotára.')
                            ->rows(4)
                            ->maxLength(2000),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Cím')->searchable()->wrap(),
                TextColumn::make('status')->label('Állapot')->badge(),
                TextColumn::make('landing_title')
                    ->label('Landing')
                    ->state(fn (DevelopmentRequest $record) => $record->landing?->adminTitle())
                    ->placeholder('–'),
                TextColumn::make('created_at')->label('Beérkezett')->dateTime('Y. m. d.')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Állapot')->options(DevelopmentRequestStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $new = DevelopmentRequest::query()->where('status', DevelopmentRequestStatus::New)->count();

        return $new > 0 ? (string) $new : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDevelopmentRequests::route('/'),
            'edit' => EditDevelopmentRequest::route('/{record}'),
        ];
    }
}
