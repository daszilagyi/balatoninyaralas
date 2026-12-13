<?php

namespace App\Filament\Resources\Leads\Actions;

use App\Landing\PlanDocument;
use App\Models\LandingSubmission;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/** A programterv (PDF) megnézése, időzítése és leállítása egy lead adatlapján. */
class PlanActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [
            Action::make('planPdf')
                ->label('Terv PDF')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->visible(fn (LandingSubmission $record) => $record->hasPlan())
                ->action(fn (LandingSubmission $record) => response()->streamDownload(
                    fn () => print (PlanDocument::pdf($record)),
                    PlanDocument::filename($record),
                    ['Content-Type' => 'application/pdf'],
                )),

            Action::make('planSchedule')
                ->label('Terv kiküldése')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->authorize('update')
                ->visible(fn (LandingSubmission $record) => $record->hasPlan() && ! $record->is_test)
                ->modalDescription(fn (LandingSubmission $record) => $record->plan_sent_at === null
                    ? 'A vendég a megadott időpontban, e-mailben, PDF-ben kapja meg a tervét.'
                    : 'A vendég már megkapta a tervét ('.$record->plan_sent_at->timezone(config('app.timezone'))->format('Y. m. d. H:i').'), most újra elküldöd.')
                ->modalSubmitActionLabel('Időzítés')
                ->fillForm(fn (LandingSubmission $record) => ['plan_send_at' => $record->plan_send_at ?? now()])
                ->schema([
                    DateTimePicker::make('plan_send_at')
                        ->label('Mikor menjen ki?')
                        ->seconds(false)
                        ->helperText('A mostani időponttal pár percen belül elindul.')
                        ->required(),
                ])
                ->action(function (LandingSubmission $record, array $data) {
                    $record->forceFill(['plan_send_at' => Carbon::parse($data['plan_send_at'], config('app.timezone')), 'plan_error' => null])->save();

                    Notification::make()->success()->title('A terv kiküldése időzítve')->send();
                }),

            Action::make('planCancel')
                ->label('Terv leállítása')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->authorize('update')
                ->visible(fn (LandingSubmission $record) => $record->plan_send_at !== null)
                ->requiresConfirmation()
                ->modalDescription('A terv nem megy ki a vendégnek. Később bármikor újra időzítheted.')
                ->action(function (LandingSubmission $record) {
                    $record->forceFill(['plan_send_at' => null])->save();

                    Notification::make()->success()->title('A terv kiküldése leállítva')->send();
                }),
        ];
    }
}
