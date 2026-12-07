<?php

namespace App\Landing;

use App\Landing\Blocks\AudienceBlock;
use App\Landing\Blocks\BenefitsBlock;
use App\Landing\Blocks\Block;
use App\Landing\Blocks\CtaBlock;
use App\Landing\Blocks\FactsBlock;
use App\Landing\Blocks\FaqBlock;
use App\Landing\Blocks\FormBlock;
use App\Landing\Blocks\GalleryBlock;
use App\Landing\Blocks\HeroBlock;
use App\Landing\Blocks\OfferBlock;
use App\Landing\Blocks\QuizBlock;
use App\Landing\Blocks\ResultBlock;
use App\Landing\Blocks\TextBlock;

/**
 * Az engedélyezett blokktípusok. Ami nincs itt, az nem kerülhet landingre.
 */
final class BlockRegistry
{
    /** @var list<class-string<Block>> */
    private const BLOCKS = [
        HeroBlock::class,
        TextBlock::class,
        BenefitsBlock::class,
        AudienceBlock::class,
        FactsBlock::class,
        FaqBlock::class,
        GalleryBlock::class,
        OfferBlock::class,
        QuizBlock::class,
        FormBlock::class,
        ResultBlock::class,
        CtaBlock::class,
    ];

    /** @return array<string, class-string<Block>> típus => osztály */
    public static function all(): array
    {
        $blocks = [];
        foreach (self::BLOCKS as $class) {
            $blocks[$class::type()] = $class;
        }

        return $blocks;
    }

    /** @return class-string<Block>|null */
    public static function find(mixed $type): ?string
    {
        return is_string($type) ? (self::all()[$type] ?? null) : null;
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(self::all());
    }
}
