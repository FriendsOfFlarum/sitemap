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

namespace FoF\Sitemap\Resources;

use Carbon\Carbon;
use Flarum\User\Guest;
use Flarum\User\User as Model;
use FoF\Sitemap\Sitemap\Frequency;
use Illuminate\Database\Eloquent\Builder;

class User extends Resource
{
    public function query(): Builder
    {
        $query = Model::whereVisibleTo(new Guest())
            ->where('comment_count', '>=', self::minimum(static::$settings->get('fof-sitemap.model.user.comments.minimum_item_threshold')));

        if (static::$settings->get('fof-sitemap.riskyPerformanceImprovements')) {
            // This is a risky statement for the same reasons as the Discussion resource
            $query->select([
                'id',
                'username',
                'last_seen_at',
                'joined_at',
            ]);
        }

        return $query;
    }

    public function url($model): string
    {
        return $this->generateRouteUrl('user', [
            'username' => $this->generateModelSlug(Model::class, $model),
        ]);
    }

    public function priority(): float
    {
        return 0.5;
    }

    public function frequency(): string
    {
        return Frequency::DAILY;
    }

    public function enabled(): bool
    {
        return !static::$settings->get('fof-sitemap.excludeUsers');
    }

    public function lastModifiedAt($model): ?Carbon
    {
        return null;
    }

    public function dynamicFrequency($model): string
    {
        $lastSeen = $model->last_seen_at ?? $model->joined_at;
        $daysSinceActivity = $lastSeen->diffInDays(Carbon::now(), true);

        if ($daysSinceActivity < 7) {
            return Frequency::WEEKLY;
        }
        if ($daysSinceActivity < 30) {
            return Frequency::MONTHLY;
        }

        return Frequency::YEARLY;
    }

    /**
     * A minimum emptied on the settings page falls back to the default rather than listing everything.
     */
    private static function minimum(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 5;
    }
}
