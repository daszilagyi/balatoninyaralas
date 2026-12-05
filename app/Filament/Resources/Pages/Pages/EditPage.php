<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Actions\ArchiveContent;
use App\Actions\DeleteContent;
use App\Actions\PublishContent;
use App\Actions\SaveDraft;
use App\Enums\ContentStatus;
use App\Filament\Concerns\ReportsContentValidation;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Support\Actor;
use App\Support\Site;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Page $record
 */
class EditPage extends EditRecord
{
    use ReportsContentValidation;

    protected static string $resource = PageResource::class;

    public function getTitle(): string
    {
        return $this->record->adminTitle();
    }

    /**
     * Az űrlap a munkapéldányt mutatja (ha nincs, az élő változatot).
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->record->workingCopy();
    }

    /**
     * „Mentés”: csak a munkapéldány (draft) változik, az élő oldal nem.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->withFormErrors(fn () => app(SaveDraft::class)->handle($record, $data, Actor::user(auth()->user())));
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Piszkozat mentve – az élő oldal nem változott';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('Élő oldal')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn () => $this->record->liveUrl(Site::defaultLocale()) ?? $this->record->liveUrl($this->record->liveLocales()[0] ?? Site::defaultLocale()))
                ->openUrlInNewTab()
                ->visible(fn () => $this->record->liveLocales() !== []),

            Action::make('publish')
                ->label('Publikálás')
                ->icon(Heroicon::OutlinedRocketLaunch)
                ->color('success')
                ->authorize('publish')
                ->requiresConfirmation()
                ->modalHeading('Publikálás')
                ->modalDescription('A mentett munkapéldány minden teljesen kitöltött nyelven élesedik. A hiányos nyelvek nem jelennek meg.')
                ->modalSubmitActionLabel('Mentés és publikálás')
                ->action(function () {
                    // Előbb a képernyőn lévő módosítások mentése a munkapéldányba.
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    $page = $this->withFormErrors(fn () => app(PublishContent::class)->handle($this->record->refresh(), Actor::user(auth()->user())));

                    $this->refreshAfterAction();

                    Notification::make()
                        ->success()
                        ->title('Publikálva')
                        ->body('Élő nyelvek: '.strtoupper(implode(', ', $page->liveLocales()) ?: '–'))
                        ->send();
                }),

            Action::make('archive')
                ->label('Archiválás')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('warning')
                ->authorize('archive')
                ->requiresConfirmation()
                ->modalDescription('Az oldal minden nyelven eltűnik az élő oldalról (404). A tartalom és a verziók megmaradnak, újrapublikálható.')
                ->visible(fn () => $this->record->status === ContentStatus::Published)
                ->action(function () {
                    app(ArchiveContent::class)->handle($this->record, Actor::user(auth()->user()));
                    $this->refreshAfterAction();

                    Notification::make()->success()->title('Archiválva')->send();
                }),

            DeleteAction::make()
                ->using(fn (Page $record) => app(DeleteContent::class)->handle($record) ?? true),
        ];
    }

    private function refreshAfterAction(): void
    {
        $this->record->refresh()->load('slugs');
        $this->fillForm();
        $this->dispatch('revisions-updated');
    }
}
