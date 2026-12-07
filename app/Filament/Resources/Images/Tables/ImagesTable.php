<?php

namespace App\Filament\Resources\Images\Tables;

use App\Models\Image;
use App\Support\Site;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ImagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('media'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('thumb')
                    ->label('')
                    ->state(fn (Image $record) => $record->thumbUrl())
                    ->imageWidth(96)
                    ->imageHeight(64),
                TextColumn::make('title')
                    ->label('Megnevezés')
                    ->searchable()
                    ->description(fn (Image $record) => "#{$record->id}"),
                TextColumn::make('size')
                    ->label('Méret')
                    ->state(fn (Image $record) => $record->width ? "{$record->width} × {$record->height}" : '–'),
                TextColumn::make('alt_status')
                    ->label('Leírás')
                    ->state(fn (Image $record) => collect(Site::locales())
                        ->map(fn (string $locale) => strtoupper($locale).($record->altText($locale) ? ' ✓' : ' –'))
                        ->implode('  ')),
                TextColumn::make('created_at')
                    ->label('Feltöltve')
                    ->dateTime('Y. m. d.')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
