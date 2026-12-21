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

namespace FoF\Sitemap;

use Flarum\Api\Resource;
use Flarum\Extend;
use Flarum\Foundation\Paths;
use Flarum\Http\UrlGenerator;
use FoF\Sitemap\Extend\Robots;
use FoF\Sitemap\Robots\Entries\TagEntry;

return [
    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    (new Extend\Routes('forum'))
        ->get('/sitemap.xml', 'fof-sitemap-index', Controllers\SitemapController::class)
        ->get('/sitemap-{id:\d+}.xml', 'fof-sitemap-set', Controllers\SitemapController::class)
        ->get('/robots.txt', 'fof-sitemap-robots-index', Controllers\RobotsController::class),

    (new Extend\Routes('api'))
        ->delete('/fof-sitemap/build', 'fof-sitemap.build', Api\BuildSitemapController::class),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\ApiResource(Resource\ForumResource::class))
        ->fields(ForumResourceFields::class),

    (new Extend\ServiceProvider())
        ->register(Providers\Provider::class)
        ->register(Providers\DeployProvider::class)
        ->register(Providers\RobotsProvider::class),

    (new Extend\Middleware('api'))
        ->add(Middleware\ApiRobotsHeader::class),

    (new Extend\Console())
        ->command(Console\BuildSitemapCommand::class)
        ->schedule(Console\BuildSitemapCommand::class, new Console\BuildSitemapSchedule()),

    (new Extend\Filesystem())
        ->disk('flarum-sitemaps', function (Paths $paths, UrlGenerator $url) {
            return [
                'root'   => "$paths->public/sitemaps",
                'url'    => $url->to('forum')->path('sitemaps'),
            ];
        }),

    (new Extend\Settings())
        ->default('fof-sitemap.mode', 'run')
        ->default('fof-sitemap.frequency', 'daily')
        ->default('fof-sitemap.excludeUsers', false)
        ->default('fof-sitemap.excludeTags', false)
        ->default('fof-sitemap.model.user.comments.minimum_item_threshold', 5)
        ->default('fof-sitemap.model.tags.discussion.minimum_item_threshold', 5)
        ->default('fof-sitemap.riskyPerformanceImprovements', false)
        ->default('fof-sitemap.include_priority', false)
        ->default('fof-sitemap.include_changefreq', false),

    (new Extend\Event())
        ->subscribe(Listeners\SettingsListener::class),

    // Conditionally add TagEntry only when flarum/tags extension is enabled
    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-tags', fn () => [
            (new Robots())
                ->addEntry(TagEntry::class),
        ]),
];
