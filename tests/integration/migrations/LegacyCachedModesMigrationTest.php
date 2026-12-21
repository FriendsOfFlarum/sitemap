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

namespace FoF\Sitemap\Tests\integration\migrations;

use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class LegacyCachedModesMigrationTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-sitemap');
    }

    #[Test]
    #[DataProvider('modes')]
    public function legacy_cached_modes_become_multi_file(string $saved, string $expected): void
    {
        $this->app();
        $db = $this->database();
        $db->table('settings')->where('key', 'fof-sitemap.mode')->delete();
        $db->table('settings')->insert(['key' => 'fof-sitemap.mode', 'value' => $saved]);

        $migration = require __DIR__.'/../../../migrations/2026_12_21_000000_rename_legacy_cached_modes.php';
        $migration['up']($db->getSchemaBuilder());

        $this->assertSame($expected, $db->table('settings')->where('key', 'fof-sitemap.mode')->value('value'));
    }

    public static function modes(): array
    {
        return [
            'cache'      => ['cache', 'multi-file'],
            'cache-disk' => ['cache-disk', 'multi-file'],
            'multi-file' => ['multi-file', 'multi-file'],
            'run'        => ['run', 'run'],
        ];
    }
}
