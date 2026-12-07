<?php

namespace App\Filament\Resources\Pages\RelationManagers;

use App\Actions\RestoreRevision;
use App\Enums\ActorType;
use App\Models\Revision;
use App\Support\Actor;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Verziólista (oldalaknál és landingeknél): bármely verzió visszatölthető a munkapéldányba.
 */
class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    protected static ?string $title = 'Verziók';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    #[On('revisions-updated')]
    public function refreshRevisions(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('actor'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Időpont')
                    ->dateTime('Y. m. d. H:i:s'),
                TextColumn::make('event')
                    ->label('Esemény')
                    ->badge(),
                TextColumn::make('actor')
                    ->label('Ki')
                    ->state(fn (Revision $record) => ($record->actor?->name ?? 'Rendszer')
                        .($record->actor_type === ActorType::Mcp ? ' (Claude)' : '')),
                TextColumn::make('summary')
                    ->label('Magyar cím')
                    ->state(fn (Revision $record) => $record->data['title']['hu'] ?? '–')
                    ->limit(60),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label('Visszatöltés')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->requiresConfirmation()
                    ->modalDescription('Ez a verzió a munkapéldányba töltődik. Az élő oldal nem változik, amíg nem publikálod.')
                    ->action(function (Revision $record) {
                        $content = app(RestoreRevision::class)->handle($record, Actor::user(auth()->user()));

                        Notification::make()->success()->title('Verzió visszatöltve a munkapéldányba')->send();

                        // Oldalaknál és landingeknél is: vissza a saját szerkesztőoldalra.
                        $this->redirect($this->getPageClass()::getUrl(['record' => $content]));
                    }),
            ])
            ->paginated([10, 25, 50]);
    }
}
