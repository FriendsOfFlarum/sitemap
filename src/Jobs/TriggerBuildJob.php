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

namespace FoF\Sitemap\Jobs;

use Flarum\Queue\AbstractJob;
use FoF\Sitemap\Generate\Generator;
use Psr\Log\LoggerInterface;

class TriggerBuildJob extends AbstractJob
{
    public static ?string $onQueue = null;

    public function __construct()
    {
        if (static::$onQueue) {
            $this->onQueue(static::$onQueue);
        }
    }

    public function handle(): void
    {
        $logger = resolve(LoggerInterface::class);
        $logger->debug('[FoF Sitemap] TriggerBuildJob.handle() called');

        /** @var Generator $generator */
        $generator = resolve(Generator::class);
        $logger->debug('[FoF Sitemap] Generator resolved: '.get_class($generator));

        $generator->generate();

        $logger->debug('[FoF Sitemap] Generator.generate() completed');
    }
}
