<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected string $staticPath;

    protected function setUp(): void
    {
        parent::setUp();

        // A statikus fájlok tesztenként külön ideiglenes mappába kerülnek.
        $this->staticPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mbh-static-'.bin2hex(random_bytes(6));
        config([
            'site.static_path' => $this->staticPath,
            'app.url' => 'https://mybalatonholiday.test',
            'site.admin_emails' => ['admin@example.com', 'editor@example.com'],
            'site.indexable' => false,
        ]);
        url()->forceRootUrl('https://mybalatonholiday.test');

        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->staticPath);

        parent::tearDown();
    }
}
