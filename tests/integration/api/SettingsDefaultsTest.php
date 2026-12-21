<?php

/*
 * This file is part of fof/sitemap.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 *
 */

namespace FoF\Sitemap\Tests\integration\api;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class SettingsDefaultsTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-sitemap');
    }

    /**
     * The admin page compares each field with the payload's settings; a key
     * missing there makes a fresh forum open the page with unsaved changes.
     */
    #[Test]
    #[DataProvider('adminPageSettings')]
    public function every_setting_on_the_admin_page_has_a_default(string $key): void
    {
        $settings = $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->all();

        $this->assertArrayHasKey($key, $settings);
        $this->assertNotNull($settings[$key]);
    }

    public static function adminPageSettings(): array
    {
        $admin = __DIR__.'/../../../js/src/admin';
        $source = file_get_contents("$admin/extend.tsx").file_get_contents("$admin/customSettings.tsx");
        preg_match_all("/setting: '([^']+)'/", $source, $matches);

        if (count($matches[1]) === 0) {
            throw new \RuntimeException('No settings found on the admin page.');
        }

        return array_map(fn (string $key) => [$key], array_unique($matches[1]));
    }
}
