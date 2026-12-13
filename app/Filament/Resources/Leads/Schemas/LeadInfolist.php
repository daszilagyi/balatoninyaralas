<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Actions\StoreSubmission;
use App\Enums\VerbalConsentChannel;
use App\Models\LandingSubmission;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class LeadInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Kapcsolat')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')->label('Név')->placeholder('–'),
                        TextEntry::make('email')->label('E-mail')->copyable(),
                        TextEntry::make('phone')->label('Telefon')->placeholder('–')->copyable(),
                        TextEntry::make('callback_requested')
                            ->label('Visszahívást kér')
                            ->formatStateUsing(fn (bool $state) => $state ? 'Igen' : 'Nem'),
                        TextEntry::make('details_readable')
                            ->label('További adatok')
                            ->state(fn (LandingSubmission $record) => collect($record->details ?? [])
                                ->map(fn ($value, string $key) => (StoreSubmission::FIELD_LABELS[$key] ?? $key).': '.(is_array($value) ? implode(' | ', $value) : $value))
                                ->values()
                                ->all())
                            ->listWithLineBreaks()
                            ->placeholder('–')
                            ->columnSpanFull(),
                    ]),

                Section::make('Kvízválaszok')
                    ->schema([
                        KeyValueEntry::make('answers_readable')
                            ->hiddenLabel()
                            ->keyLabel('Kérdés')
                            ->valueLabel('Válasz')
                            ->state(fn (LandingSubmission $record) => $record->readableAnswers()),
                    ])
                    ->visible(fn (LandingSubmission $record) => filled($record->answers)),

                Section::make('Kampány és hozzájárulás')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('landing')
                            ->label('Landing')
                            ->state(fn (LandingSubmission $record) => $record->landing?->adminTitle() ?? '(törölt landing)'),
                        TextEntry::make('locale')->label('Nyelv')->formatStateUsing(fn (string $state) => strtoupper($state)),
                        TextEntry::make('status')->label('Állapot')->badge(),
                        TextEntry::make('utm_readable')
                            ->label('Forrás (UTM)')
                            ->state(fn (LandingSubmission $record) => collect($record->utm ?? [])->map(fn ($value, $key) => "{$key}: {$value}")->values()->all())
                            ->listWithLineBreaks()
                            ->placeholder('–'),
                        TextEntry::make('consent_privacy')
                            ->label('Adatkezelési hozzájárulás')
                            ->state(fn (LandingSubmission $record) => self::consent($record->consents['privacy'] ?? null)),
                        TextEntry::make('consent_marketing')
                            ->label('Marketing-hozzájárulás')
                            ->state(fn (LandingSubmission $record) => self::consent($record->consents['marketing'] ?? null).($record->marketing_withdrawn_at ? ' – visszavonva: '.$record->marketing_withdrawn_at->timezone(config('app.timezone'))->format('Y. m. d. H:i') : '')),
                        TextEntry::make('newsletter')
                            ->label('Hírlevéllista (MailerLite)')
                            ->state(fn (LandingSubmission $record) => $record->newsletter_status === null ? null : implode(' – ', array_filter([
                                $record->newsletter_status->getLabel(),
                                $record->newsletter_status_at?->timezone(config('app.timezone'))->format('Y. m. d. H:i'),
                                $record->newsletter_note,
                            ])))
                            ->placeholder('–'),
                        TextEntry::make('plan_state')
                            ->label('Programterv (PDF)')
                            ->state(function (LandingSubmission $record) {
                                $format = fn (Carbon $date) => $date->timezone(config('app.timezone'))->format('Y. m. d. H:i');

                                return array_values(array_filter([
                                    $record->plan_sent_at ? ($record->plan_channel === 'mailerlite' ? 'Link átadva a MailerLite-nak – ' : 'Elküldve – ').$format($record->plan_sent_at) : null,
                                    $record->plan_send_at ? 'Időzítve – '.$format($record->plan_send_at) : null,
                                    $record->plan_error,
                                ])) ?: null;
                            })
                            ->listWithLineBreaks()
                            ->placeholder('–')
                            ->visible(fn (LandingSubmission $record) => $record->hasPlan()),
                        TextEntry::make('is_test')
                            ->label('Tesztkitöltés (előnézetből)')
                            ->formatStateUsing(fn (bool $state) => $state ? 'Igen' : 'Nem'),
                        TextEntry::make('retention')
                            ->label('Automatikus törlés')
                            ->state(fn (LandingSubmission $record) => $record->created_at
                                ->copy()
                                ->add($record->is_test ? LandingSubmission::TEST_RETENTION_DAYS.' days' : LandingSubmission::RETENTION_MONTHS.' months')
                                ->format('Y. m. d.')),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>|null  $consent
     */
    private static function consent(?array $consent): string
    {
        if ($consent === null) {
            return 'Nincs';
        }

        $given = 'Igen – '.Carbon::parse($consent['at'])->timezone(config('app.timezone'))->format('Y. m. d. H:i');
        $channel = VerbalConsentChannel::tryFrom($consent['channel'] ?? '');

        if ($channel !== null) {
            return $given.' (szóban, '.mb_strtolower($channel->getLabel()).'; rögzítette: '.($consent['recorded_by_name'] ?? '–')
                .(filled($consent['note'] ?? null) ? '; '.$consent['note'] : '').')';
        }

        return $given." (szövegváltozat: {$consent['version']})";
    }
}
