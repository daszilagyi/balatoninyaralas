<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RevisionEvent: string implements HasColor, HasLabel
{
    case Saved = 'saved';
    case Published = 'published';
    case Archived = 'archived';
    case Restored = 'restored';

    public function getLabel(): string
    {
        return match ($this) {
            self::Saved => 'Mentés',
            self::Published => 'Publikálás',
            self::Archived => 'Archiválás',
            self::Restored => 'Visszaállítás',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Saved => 'gray',
            self::Published => 'success',
            self::Archived => 'warning',
            self::Restored => 'info',
        };
    }
}
