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

class InstanceCountingUrlExpander
{
    public static int $instances = 0;

    /** @var int[] the instance number of each invocation */
    public static array $calls = [];

    private int $instance;

    public function __construct()
    {
        $this->instance = ++self::$instances;
    }

    public function __invoke(Url $url, Resource $resource, mixed $item): ?array
    {
        self::$calls[] = $this->instance;

        return null;
    }
}
