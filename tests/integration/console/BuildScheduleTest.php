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

namespace FoF\Sitemap\Tests\integration\console;

use Flarum\Testing\integration\ConsoleTestCase;
use FoF\Sitemap\Extend\Sitemap;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class BuildScheduleTest extends ConsoleTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-sitemap');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function modes(): array
    {
        return [
            'runtime'           => ['run', false],
            'multi-file'        => ['multi-file', true],
            'legacy cache mode' => ['cache-disk', true],
        ];
    }

    #[Test]
    #[DataProvider('modes')]
    public function the_scheduled_build_runs_only_when_the_sitemap_is_stored(string $mode, bool $runs): void
    {
        $this->setting('fof-sitemap.mode', $mode);

        $this->assertSame($runs, $this->buildEvent()->filtersPass($this->app()->getContainer()));
    }

    #[Test]
    public function a_forced_cached_forum_builds_on_schedule_whatever_the_mode(): void
    {
        $this->extend((new Sitemap())->forceCached());
        $this->setting('fof-sitemap.mode', 'run');

        $this->assertTrue($this->buildEvent()->filtersPass($this->app()->getContainer()));
    }

    private function buildEvent(): Event
    {
        $schedule = $this->app()->getContainer()->make(Schedule::class);

        foreach ($schedule->events() as $event) {
            if (str_contains((string) $event->command, 'fof:sitemap:build')) {
                return $event;
            }
        }

        $this->fail('fof:sitemap:build is not scheduled.');
    }
}
