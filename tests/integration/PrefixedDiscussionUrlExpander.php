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

use Flarum\Discussion\Discussion as DiscussionModel;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Sitemap\Resources\Resource;
use FoF\Sitemap\Sitemap\Alternative;
use FoF\Sitemap\Sitemap\Url;

class PrefixedDiscussionUrlExpander
{
    public function __construct(
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function __invoke(Url $url, Resource $resource, mixed $item): ?array
    {
        if (!$item instanceof DiscussionModel) {
            return null;
        }

        $alternatives = [];
        foreach (explode(',', $this->settings->get('fof-sitemap-test.url_prefixes')) as $prefix) {
            $alternatives[] = new Alternative($prefix, str_replace('/d/', "/$prefix/d/", $url->location));
        }

        return array_map(fn (Alternative $alternative) => $url->withLocation($alternative->href)->withAlternatives($alternatives), $alternatives);
    }
}
