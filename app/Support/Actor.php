<?php

namespace App\Support;

use App\Enums\ActorType;
use App\Models\User;

/**
 * Ki végzi a műveletet: admin-felhasználó vagy az ő nevében dolgozó Claude (MCP).
 */
final readonly class Actor
{
    public function __construct(
        public ActorType $type,
        public ?User $user = null,
    ) {}

    public static function user(?User $user): self
    {
        return new self(ActorType::User, $user);
    }

    public static function mcp(User $user): self
    {
        return new self(ActorType::Mcp, $user);
    }

    /** Parancssor, seeder, telepítés. */
    public static function system(): self
    {
        return new self(ActorType::User, null);
    }
}
