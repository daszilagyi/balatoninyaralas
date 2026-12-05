<?php

namespace Database\Seeders;

use App\Actions\PublishContent;
use App\Actions\SaveDraft;
use App\Enums\UserRole;
use App\Models\Page;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Helyi/staging alapadatok: admin felhasználó és publikált főoldal (hu, en).
     */
    public function run(): void
    {
        $email = config('site.admin_emails')[0] ?? 'admin@mybalatonholiday.com';
        $password = env('SEED_ADMIN_PASSWORD');
        $generated = blank($password);

        // Szerveren a seed kimenete a (nyilvános) Actions-naplóba kerül: ott nem generálunk és nem írunk ki jelszót.
        if ($generated && ! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Állítsd be a SEED_ADMIN_PASSWORD-öt a szerver .env-jében a seed előtt (utána töröld).');
        }

        $password = $generated ? Str::password(16, symbols: false) : $password;

        $admin = User::query()->firstOrNew(['email' => $email]);
        $admin->forceFill([
            'name' => 'Adminisztrátor',
            'password' => $password,
            'role' => UserRole::Admin,
            'mcp_can_publish' => false,
            'email_verified_at' => now(),
        ])->save();

        $this->command?->info($generated
            ? "Admin: {$email} / jelszó: {$password}"
            : "Admin: {$email} (jelszó: SEED_ADMIN_PASSWORD)");

        if (Page::query()->where('is_home', true)->exists()) {
            return;
        }

        $home = app(SaveDraft::class)->handle(new Page, [
            'is_home' => true,
            'title' => [
                'hu' => 'Üdvözlünk a Balatonnál',
                'en' => 'Welcome to Lake Balaton',
            ],
            'body' => [
                'hu' => '<p>Saját szállásaink a Balaton partján várnak: nyugodt pihenés, napsütés és tiszta víz.</p>',
                'en' => '<p>Our own holiday homes on the shores of Lake Balaton: quiet days, sunshine and clear water.</p>',
            ],
            'meta_description' => [
                'hu' => 'Nyaralás a Balatonnál saját szállásokkal.',
                'en' => 'Holidays at Lake Balaton in our own holiday homes.',
            ],
        ], Actor::user($admin));

        app(PublishContent::class)->handle($home, Actor::user($admin));
    }
}
