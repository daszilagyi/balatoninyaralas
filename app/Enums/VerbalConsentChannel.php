<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Hogyan adta meg a vendég szóban a marketing-hozzájárulását. */
enum VerbalConsentChannel: string implements HasLabel
{
    case Phone = 'phone';
    case InPerson = 'in_person';

    public function getLabel(): string
    {
        return match ($this) {
            self::Phone => 'Telefonon',
            self::InPerson => 'Személyesen',
        };
    }
}
