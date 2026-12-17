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

namespace FoF\Sitemap\Tests\integration;

use FoF\Sitemap\Resources\Resource;
use FoF\Sitemap\Sitemap\Url;

/**
 * Keeps every URL unchanged and counts how often it is constructed and invoked.
 */
class CountingUrlExpander
{
    public static int $instances = 0;
    public static int $invocations = 0;

    public function __construct()
    {
        static::$instances++;
    }

    public function __invoke(Url $url, Resource $resource, mixed $item): ?array
    {
        static::$invocations++;

        return null;
    }
}
