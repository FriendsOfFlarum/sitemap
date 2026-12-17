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

namespace FoF\Sitemap\Tests\Unit\Sitemap;

use Carbon\Carbon;
use Flarum\Testing\unit\TestCase;
use FoF\Sitemap\Sitemap\Alternative;
use FoF\Sitemap\Sitemap\Url;
use PHPUnit\Framework\Attributes\Test;

class UrlTest extends TestCase
{
    #[Test]
    public function with_location_returns_a_copy_with_the_new_location()
    {
        $lastModified = Carbon::create(2023, 1, 1);
        $alternatives = [new Alternative('en', 'https://example.com/en/d/1')];
        $url = new Url('https://example.com/d/1', $lastModified, 'daily', 0.5, $alternatives);

        $copy = $url->withLocation('https://example.com/de/d/1');

        $this->assertNotSame($url, $copy);
        $this->assertSame('https://example.com/de/d/1', $copy->location);
        $this->assertSame($lastModified, $copy->lastModified);
        $this->assertSame('daily', $copy->changeFrequency);
        $this->assertSame(0.5, $copy->priority);
        $this->assertSame($alternatives, $copy->alternatives);
        $this->assertSame('https://example.com/d/1', $url->location);
    }

    #[Test]
    public function with_alternatives_returns_a_copy_with_the_new_alternatives()
    {
        $url = new Url('https://example.com/d/1', null, 'weekly', 0.8);
        $alternatives = [
            new Alternative('en', 'https://example.com/en/d/1'),
            new Alternative('x-default', 'https://example.com/d/1'),
        ];

        $copy = $url->withAlternatives($alternatives);

        $this->assertNotSame($url, $copy);
        $this->assertSame($alternatives, $copy->alternatives);
        $this->assertSame('https://example.com/d/1', $copy->location);
        $this->assertSame('weekly', $copy->changeFrequency);
        $this->assertSame(0.8, $copy->priority);
        $this->assertNull($url->alternatives);
    }

    #[Test]
    public function with_alternatives_null_removes_the_alternatives()
    {
        $url = new Url('https://example.com/d/1', null, null, null, [new Alternative('en', 'https://example.com/en/d/1')]);

        $this->assertNull($url->withAlternatives(null)->alternatives);
        $this->assertCount(1, $url->alternatives);
    }
}
