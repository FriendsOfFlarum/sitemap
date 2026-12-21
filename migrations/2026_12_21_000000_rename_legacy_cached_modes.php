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

use Illuminate\Database\Schema\Builder;

// `cache` and `cache-disk` build the same files as `multi-file`, which the settings page offers instead.
return [
    'up' => function (Builder $schema) {
        $schema->getConnection()->table('settings')
            ->where('key', 'fof-sitemap.mode')
            ->whereIn('value', ['cache', 'cache-disk'])
            ->update(['value' => 'multi-file']);
    },
    'down' => function (Builder $schema) {
        // Nothing to restore: the old names behave exactly like `multi-file`.
    },
];
