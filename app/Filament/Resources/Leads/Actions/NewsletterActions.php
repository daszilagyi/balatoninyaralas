<?php

namespace App\Filament\Resources\Leads\Actions;

use App\Actions\RecordVerbalMarketingConsent;
use App\Enums\VerbalConsentChannel;
use App\Models\LandingSubmission;
use App\Support\MailerLite;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * „Hírlevéllistára”: a kijelölt leadek (vagy egy lead) átadása a MailerLite-nak szóban
 * kért marketinges megkeresés alapján.
 */
class NewsletterActions
{
    private const DESCRIPTION = 'A kiválasztott vendégek a MailerLite-ban a kampányuk (landing) csoportjába kerülnek. Csak azt küldd át, aki tényleg kérte az ajánlatokat: a hozzájárulást később igazolni kell tudni. Akinél az űrlapon már megvan a hozzájárulás, ott az marad érvényben.';

    public static function bulk(): BulkAction
    {
        return BulkAction::make('newsletter')
            ->label('Hírlevéllistára (MailerLite)')
            ->icon(Heroicon::OutlinedEnvelope)
            ->modalHeading('Kijelöltek a hírlevéllistára')
            ->modalDescription(self::DESCRIPTION)
            ->modalSubmitActionLabel('Átküldés')
            ->schema(self::schema())
            ->deselectRecordsAfterCompletion()
            ->action(fn (Collection $records, array $data) => self::run($records, $data));
    }

    public static function single(): Action
    {
        return Action::make('newsletter')
            ->label('Hírlevéllistára')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->authorize('update')
            ->visible(fn (LandingSubmission $record) => ! $record->is_test && $record->landing !== null && ! $record->isOnNewsletter())
            ->modalHeading('Hírlevéllistára (MailerLite)')
            ->modalDescription(self::DESCRIPTION)
            ->modalSubmitActionLabel('Átküldés')
            ->schema(self::schema())
            ->action(fn (LandingSubmission $record, array $data) => self::run([$record], $data));
    }

    /** @return list<DateTimePicker|Select|TextInput|Checkbox> */
    private static function schema(): array
    {
        return [
            Select::make('channel')
                ->label('Hogyan kérte?')
                ->options(VerbalConsentChannel::class)
                ->required(),
            DateTimePicker::make('consent_at')
                ->label('Mikor kérte?')
                ->seconds(false)
                ->default(fn () => now())
                ->maxDate(fn () => now())
                ->required(),
            TextInput::make('note')
                ->label('Megjegyzés')
                ->placeholder('pl. visszahíváskor kérte a tavaszi ajánlatokat')
                ->maxLength(200),
            Checkbox::make('confirmed')
                ->label('Megerősítem, hogy minden kijelölt vendég kérte, hogy e-mailben ajánlatokat kapjon.')
                ->accepted()
                ->validationMessages(['accepted' => 'Az átküldéshez ezt meg kell erősíteni.']),
        ];
    }

    /**
     * @param  iterable<LandingSubmission>  $records
     * @param  array<string, mixed>  $data
     */
    private static function run(iterable $records, array $data): void
    {
        $channel = $data['channel'];
        $result = app(RecordVerbalMarketingConsent::class)->handle(
            $records,
            Carbon::parse($data['consent_at'], config('app.timezone')),
            $channel instanceof VerbalConsentChannel ? $channel : VerbalConsentChannel::from($channel),
            filled($data['note'] ?? null) ? trim($data['note']) : null,
            auth()->user(),
        );

        $lines = array_filter([
            $result['already'] > 0 ? "{$result['already']} már a listán van." : null,
            $result['unsubscribed'] > 0 ? "{$result['unsubscribed']} kimaradt, mert a megadott időpont után leiratkozott." : null,
            $result['skipped'] > 0 ? "{$result['skipped']} kimaradt (tesztkitöltés vagy törölt landing)." : null,
            $result['queued'] > 0 && MailerLite::brands() === [] ? 'A MailerLite-kapcsolat még nincs beállítva: a hozzájárulás rögzítve, az átadás a bekapcsolás után történik meg.' : null,
        ]);

        $notification = Notification::make()
            ->title($result['queued'] > 0 ? "{$result['queued']} vendég átadásra vár, pár percen belül átkerül." : 'Nem volt átküldhető vendég.')
            ->body($lines === [] ? null : implode(' ', $lines));

        ($result['queued'] > 0 ? $notification->success() : $notification->warning())->send();
    }
}
