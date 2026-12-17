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
    public function with_location_and_with_alternatives_return_modified_copies()
    {
        $lastModified = Carbon::create(2023, 1, 1);
        $alternatives = [new Alternative('a', 'https://example.com/a/d/1')];
        $url = new Url('https://example.com/d/1', $lastModified, 'daily', 0.5, $alternatives);

        $copy = $url->withLocation('https://example.com/b/d/1')->withAlternatives(null);

        $this->assertNotSame($url, $copy);
        $this->assertSame('https://example.com/b/d/1', $copy->location);
        $this->assertNull($copy->alternatives);
        $this->assertEquals($lastModified, $copy->lastModified);
        $this->assertNotSame($lastModified, $copy->lastModified);
        $this->assertSame('daily', $copy->changeFrequency);
        $this->assertSame(0.5, $copy->priority);
        $this->assertSame('https://example.com/d/1', $url->location);
        $this->assertSame($alternatives, $url->alternatives);
    }
}
