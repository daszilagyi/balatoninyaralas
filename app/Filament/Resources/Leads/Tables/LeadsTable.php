<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Enums\LeadStatus;
use App\Models\Landing;
use App\Models\LandingSubmission;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeadsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('landing'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Beérkezett')
                    ->dateTime('Y. m. d. H:i')
                    ->sortable(),
                TextColumn::make('landing')
                    ->label('Landing')
                    ->state(fn (LandingSubmission $record) => $record->landing?->adminTitle() ?? '(törölt landing)')
                    ->limit(40),
                TextColumn::make('name')
                    ->label('Név')
                    ->placeholder('–'),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->copyable(),
                TextColumn::make('locale')
                    ->label('Nyelv')
                    ->formatStateUsing(fn (string $state) => strtoupper($state)),
                IconColumn::make('callback_requested')
                    ->label('Visszahívás')
                    ->boolean()
                    ->trueIcon('heroicon-o-phone')
                    ->trueColor('warning')
                    ->falseIcon(''),
                TextColumn::make('status')
                    ->label('Állapot')
                    ->badge(),
                TextColumn::make('is_test')
                    ->label('Teszt')
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'teszt' : '')
                    ->color('gray'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Állapot')
                    ->options(LeadStatus::class),
                SelectFilter::make('landing_id')
                    ->label('Landing')
                    ->options(fn () => Landing::query()->get()->mapWithKeys(fn (Landing $landing) => [$landing->getKey() => $landing->adminTitle()])->all()),
                TernaryFilter::make('is_test')
                    ->label('Tesztkitöltések')
                    ->placeholder('Tesztek nélkül')
                    ->trueLabel('Csak tesztek')
                    ->falseLabel('Mind')
                    ->queries(
                        true: fn (Builder $query) => $query->where('is_test', true),
                        false: fn (Builder $query) => $query,
                        blank: fn (Builder $query) => $query->where('is_test', false),
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                self::statusAction(),
            ]);
    }

    /** Státuszállítás (szerkesztő és adminisztrátor). */
    public static function statusAction(): Action
    {
        return Action::make('status')
            ->label('Állapot')
            ->icon(Heroicon::OutlinedFlag)
            ->color('gray')
            ->authorize('update')
            ->fillForm(fn (LandingSubmission $record) => ['status' => $record->status])
            ->schema([
                Select::make('status')
                    ->label('Állapot')
                    ->options(LeadStatus::class)
                    ->required(),
            ])
            ->action(function (LandingSubmission $record, array $data) {
                $record->forceFill(['status' => $data['status']])->save();

                Notification::make()->success()->title('Állapot mentve')->send();
            });
    }
}
