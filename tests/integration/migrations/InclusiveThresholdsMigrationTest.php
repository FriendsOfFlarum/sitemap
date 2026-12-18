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
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\Test;

class InclusiveThresholdsMigrationTest extends TestCase
{
    private const USERS = 'fof-sitemap.model.user.comments.minimum_item_threshold';
    private const TAGS = 'fof-sitemap.model.tags.discussion.minimum_item_threshold';

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-sitemap');
    }

    #[Test]
    public function saved_minimums_keep_listing_what_they_did(): void
    {
        $this->app();
        $db = $this->database();
        $db->table('settings')->whereIn('key', [self::USERS, self::TAGS])->delete();
        $db->table('settings')->insert([['key' => self::USERS, 'value' => '0'], ['key' => self::TAGS, 'value' => '5']]);

        $this->migration()['up']($db->getSchemaBuilder());

        $this->assertSame(['1', '6'], $this->values($db));

        $this->migration()['down']($db->getSchemaBuilder());

        $this->assertSame(['0', '5'], $this->values($db));
    }

    #[Test]
    public function a_minimum_of_zero_saved_after_updating_survives_a_rollback(): void
    {
        $this->app();
        $db = $this->database();
        $db->table('settings')->whereIn('key', [self::USERS, self::TAGS])->delete();
        $db->table('settings')->insert([['key' => self::USERS, 'value' => '0'], ['key' => self::TAGS, 'value' => '0']]);

        $this->migration()['down']($db->getSchemaBuilder());
        $this->migration()['up']($db->getSchemaBuilder());

        $this->assertSame(['0', '0'], $this->values($db));
    }

    #[Test]
    public function unsaved_minimums_are_left_alone(): void
    {
        $this->app();
        $db = $this->database();
        $db->table('settings')->whereIn('key', [self::USERS, self::TAGS])->delete();

        $this->migration()['up']($db->getSchemaBuilder());

        $this->assertSame(0, $db->table('settings')->whereIn('key', [self::USERS, self::TAGS])->count());
    }

    /**
     * @return array{up: callable, down: callable}
     */
    private function migration(): array
    {
        return require __DIR__.'/../../../migrations/2026_12_18_000000_make_minimum_item_thresholds_inclusive.php';
    }

    /**
     * @return list<string>
     */
    private function values(ConnectionInterface $db): array
    {
        return [
            (string) $db->table('settings')->where('key', self::USERS)->value('value'),
            (string) $db->table('settings')->where('key', self::TAGS)->value('value'),
        ];
    }
}
