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

// Saved minimums go up by one, so the `>=` comparison lists the same profiles and tags as `>` did.
$keys = [
    'fof-sitemap.model.user.comments.minimum_item_threshold',
    'fof-sitemap.model.tags.discussion.minimum_item_threshold',
];

$shift = function (Builder $schema, int $by) use ($keys) {
    $settings = $schema->getConnection()->table('settings');

    foreach ((clone $settings)->whereIn('key', $keys)->get() as $row) {
        (clone $settings)->where('key', $row->key)->update(['value' => (string) ((int) $row->value + $by)]);
    }
};

return [
    'up'   => fn (Builder $schema) => $shift($schema, 1),
    'down' => fn (Builder $schema) => $shift($schema, -1),
];
