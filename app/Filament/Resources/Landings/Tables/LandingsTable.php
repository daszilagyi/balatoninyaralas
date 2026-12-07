<?php

namespace App\Filament\Resources\Landings\Tables;

use App\Enums\ContentStatus;
use App\Models\Landing;
use App\Support\Site;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LandingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('slugs'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title_hu')
                    ->label('Cím')
                    ->state(fn (Landing $record) => $record->adminTitle())
                    ->description(fn (Landing $record) => $record->liveUrl(Site::defaultLocale()))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('title->'.Site::defaultLocale(), 'like', "%{$search}%")
                        ->orWhere('draft->title->'.Site::defaultLocale(), 'like', "%{$search}%")))
                    ->weight('medium'),
                TextColumn::make('status')
                    ->label('Állapot')
                    ->badge(),
                IconColumn::make('has_changes')
                    ->label('Publikálatlan változás')
                    ->state(fn (Landing $record) => $record->hasUnpublishedChanges())
                    ->boolean()
                    ->trueIcon('heroicon-o-pencil-square')
                    ->trueColor('warning')
                    ->falseIcon('heroicon-o-check')
                    ->falseColor('gray'),
                TextColumn::make('live_locales')
                    ->label('Élő nyelvek')
                    ->state(fn (Landing $record) => strtoupper(implode(', ', $record->liveLocales())) ?: '–'),
                TextColumn::make('brand')
                    ->label('Márka')
                    ->state(fn (Landing $record) => config('site.brands.'.($record->workingCopy()['brand']).'.name', '–'))
                    ->toggleable(isToggledHiddenByDefault: count(config('site.brands')) < 2),
                TextColumn::make('updated_at')
                    ->label('Módosítva')
                    ->dateTime('Y. m. d. H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Állapot')
                    ->options(ContentStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
