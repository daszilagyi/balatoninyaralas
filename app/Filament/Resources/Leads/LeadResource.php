<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Filament\Resources\Leads\Schemas\LeadInfolist;
use App\Filament\Resources\Leads\Tables\LeadsTable;
use App\Models\LandingSubmission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Leadek (landing-kitöltések): áttekintés és státuszállítás. Létrehozni és szerkeszteni
 * nem lehet; törölni csak adminisztrátor tud, egyébként a megőrzési idő végén törlődnek.
 */
class LeadResource extends Resource
{
    protected static ?string $model = LandingSubmission::class;

    protected static ?string $slug = 'leadek';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $modelLabel = 'lead';

    protected static ?string $pluralModelLabel = 'leadek';

    protected static ?string $navigationLabel = 'Leadek';

    protected static ?int $navigationSort = -2;

    public static function infolist(Schema $schema): Schema
    {
        return LeadInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LeadsTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $new = LandingSubmission::query()->where('status', 'new')->where('is_test', false)->count();

        return $new > 0 ? (string) $new : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeads::route('/'),
            'view' => ViewLead::route('/{record}'),
        ];
    }
}
