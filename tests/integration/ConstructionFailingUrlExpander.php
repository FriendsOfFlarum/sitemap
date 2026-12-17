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
use RuntimeException;

class ConstructionFailingUrlExpander
{
    public static bool $failOnConstruct = false;

    public function __construct()
    {
        if (self::$failOnConstruct) {
            throw new RuntimeException('Expander could not be constructed');
        }
    }

    public function __invoke(Url $url, Resource $resource, mixed $item): ?array
    {
        return null;
    }
}
