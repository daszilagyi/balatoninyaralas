<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Publikálási (és archiválási) jog Claude-on keresztül egy felhasználónak.
 * Amíg nincs felhasználókezelés az adminban, a fejlesztő ezzel kapcsolja.
 */
#[Signature('user:mcp-publish {email : A felhasználó e-mail-címe} {--off : A jog visszavonása}')]
#[Description('Claude (MCP) publikálási jogának be- vagy kikapcsolása egy felhasználónál')]
class McpPublishPermission extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("Nincs ilyen felhasználó: {$email}");

            return self::FAILURE;
        }

        $user->forceFill(['mcp_can_publish' => ! $this->option('off')])->save();

        $this->info($user->mcp_can_publish
            ? "{$email}: Claude-on keresztül publikálhat és archiválhat."
            : "{$email}: Claude-on keresztül nem publikálhat (csak munkapéldányba ment).");

        return self::SUCCESS;
    }
}
