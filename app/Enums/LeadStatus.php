<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LeadStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Callback = 'callback';
    case OfferSent = 'offer_sent';
    case Won = 'won';
    case Lost = 'lost';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Új',
            self::Callback => 'Visszahívandó',
            self::OfferSent => 'Ajánlat elküldve',
            self::Won => 'Foglalt',
            self::Lost => 'Nem lett belőle foglalás',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Callback => 'warning',
            self::OfferSent => 'gray',
            self::Won => 'success',
            self::Lost => 'danger',
        };
    }
}
