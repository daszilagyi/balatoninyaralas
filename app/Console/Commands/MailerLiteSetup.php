<?php

namespace App\Console\Commands;

use App\Http\Controllers\MailerLiteWebhookController;
use App\Support\MailerLite;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Egyszeri beállítás (fejlesztő): kipróbálja a kulcsot, és létrehozza a MailerLite-ban a
 * csoportot, a saját mezőket és a leiratkozás-jelzést (webhook), ha még nincsenek.
 * A .env-be írandó sorokat kiírja. Többször is futtatható.
 */
#[Signature('mailerlite:setup {brand? : A márka kulcsa (alapból az alapértelmezett márka)} {--group= : A csoport neve a MailerLite-ban}')]
#[Description('A MailerLite-kapcsolat ellenőrzése és egyszeri beállítása')]
class MailerLiteSetup extends Command
{
    public function handle(): int
    {
        $brand = $this->argument('brand') ?? config('site.default_brand');
        $prefix = 'BRAND_'.strtoupper($brand).'_MAILERLITE_';
        $client = MailerLite::forSetup($brand);

        if ($client === null) {
            $this->error("Nincs API-kulcs: add meg a .env-ben ({$prefix}API_KEY), majd futtasd: php artisan optimize");

            return self::FAILURE;
        }

        try {
            $existing = $client->fieldKeys();
            foreach (array_diff_key(MailerLite::FIELDS, array_flip($existing)) as $key => $name) {
                $created = $client->createField($name);
                $created === $key
                    ? $this->info("Mező létrehozva: {$name}")
                    : $this->warn("A(z) „{$name}” mező kulcsa „{$created}” lett „{$key}” helyett, ezért nem töltődik.");
            }

            $groupName = $this->option('group') ?: 'Weboldal – '.config("site.brands.{$brand}.name");
            $group = $client->findGroup($groupName) ?? $client->createGroup($groupName);

            $url = route('mailerlite.webhook', ['brand' => $brand]);
            $webhook = $client->findWebhook($url)
                ?? $client->createWebhook('mybalatonholiday leiratkozás', $url, MailerLiteWebhookController::EVENTS);
        } catch (ConnectionException) {
            $this->error('A MailerLite nem érhető el.');

            return self::FAILURE;
        } catch (RequestException $exception) {
            $this->error("A MailerLite hibát jelzett ({$exception->response->status()}): ".$exception->response->json('message'));

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('A kapcsolat működik. Ezek kerüljenek a .env-be, majd: php artisan optimize');
        $this->line("{$prefix}GROUP_ID={$group['id']}");
        $this->line(filled($webhook['secret'] ?? null)
            ? "{$prefix}WEBHOOK_SECRET={$webhook['secret']}"
            : "{$prefix}WEBHOOK_SECRET=  (a már meglévő webhook titka a MailerLite-ban: Integrations → Webhooks)");

        return self::SUCCESS;
    }
}
