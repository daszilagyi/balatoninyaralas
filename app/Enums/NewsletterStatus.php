<?php

namespace App\Enums;

/**
 * Egy hozzájárulást adó lead átadásának állapota a hírlevélküldőnek (MailerLite).
 * Üres érték: még nem próbáltuk átadni.
 */
enum NewsletterStatus: string
{
    /** A cím a hírlevéllistán van (vagy a MailerLite megerősítő levelére vár). */
    case Synced = 'synced';

    /** Átmeneti hiba: az ütemező újrapróbálja. */
    case Failed = 'failed';

    /** A MailerLite végleg nem fogadja (hibás, visszapattanó vagy spamnek jelölt cím). */
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Synced => 'Átadva',
            self::Failed => 'Sikertelen, újrapróbáljuk',
            self::Rejected => 'Nem adható át',
        };
    }
}
