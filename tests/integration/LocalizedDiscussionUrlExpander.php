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

/**
 * Turns each discussion URL into one URL per locale listed in the `fof-sitemap-test.locales` setting,
 * each carrying the alternates of all locales.
 */
class LocalizedDiscussionUrlExpander
{
    public function __construct(
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function __invoke(Url $url, Resource $resource, mixed $model): ?array
    {
        if (!$model instanceof DiscussionModel) {
            return null;
        }

        $locations = [];
        foreach (explode(',', $this->settings->get('fof-sitemap-test.locales')) as $locale) {
            $locations[$locale] = str_replace('/d/', "/$locale/d/", $url->location);
        }

        $alternatives = [];
        foreach ($locations as $locale => $location) {
            $alternatives[] = new Alternative($locale, $location);
        }

        $urls = [];
        foreach ($locations as $location) {
            $urls[] = $url->withLocation($location)->withAlternatives($alternatives);
        }

        return $urls;
    }
}
