<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Jog arra, hogy a felhasználó Claude-ja (MCP) lekérje a leadek személyes adatait
 * (leadek_lista). Csak adminisztrátornak adható; a fejlesztő kapcsolja.
 */
#[Signature('user:mcp-leads {email : A felhasználó e-mail-címe} {--off : A jog visszavonása}')]
#[Description('Claude (MCP) lead-lekérési jogának (név, e-mail, válaszok) be- vagy kikapcsolása egy adminisztrátornál')]
class McpLeadsPermission extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("Nincs ilyen felhasználó: {$email}");

            return self::FAILURE;
        }

        $enable = ! $this->option('off');
        if ($enable && ! $user->isAdmin()) {
            $this->error("{$email} nem adminisztrátor; a leadek adatait Claude-on keresztül csak adminisztrátor kérheti le.");

            return self::FAILURE;
        }

        $user->forceFill(['mcp_can_read_leads' => $enable])->save();

        $this->info($enable
            ? "{$email}: Claude-on keresztül lekérheti a leadek adatait (név, e-mail, telefon, válaszok)."
            : "{$email}: Claude-on keresztül csak összesítést lát, személyes adatot nem.");

        return self::SUCCESS;
    }
}
