<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Enums\LeadStatus;
use App\Enums\NewsletterStatus;
use App\Filament\Resources\Leads\Actions\NewsletterActions;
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
                TextColumn::make('newsletter')
                    ->label('Hírlevél')
                    ->badge()
                    ->state(fn (LandingSubmission $record) => match (true) {
                        $record->marketing_withdrawn_at !== null => 'leiratkozott',
                        ! $record->hasMarketingConsent() => 'nem kérte',
                        $record->newsletter_status === NewsletterStatus::Synced => 'a listán',
                        $record->newsletter_status === NewsletterStatus::Rejected => 'nem adható át',
                        default => 'átadásra vár',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'a listán' => 'success',
                        'átadásra vár' => 'warning',
                        'nem adható át' => 'danger',
                        default => 'gray',
                    }),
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
                SelectFilter::make('newsletter')
                    ->label('Hírlevél')
                    ->options([
                        'none' => 'Nem kérte vagy leiratkozott',
                        'waiting' => 'Kérte, még nincs a listán',
                        'synced' => 'A listán',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'none' => $query->where(fn (Builder $query) => $query->whereNull('consents->marketing->at')->orWhereNotNull('marketing_withdrawn_at')),
                        'waiting' => $query->whereNotNull('consents->marketing->at')->whereNull('marketing_withdrawn_at')
                            ->where(fn (Builder $query) => $query->whereNull('newsletter_status')->orWhere('newsletter_status', '!=', NewsletterStatus::Synced)),
                        'synced' => $query->whereNull('marketing_withdrawn_at')->where('newsletter_status', NewsletterStatus::Synced),
                        default => $query,
                    }),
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
            ])
            ->toolbarActions([
                NewsletterActions::bulk(),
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
