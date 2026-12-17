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

namespace FoF\Sitemap\Sitemap;

use Carbon\Carbon;

class Url
{
    public function __construct(
        public string $location,
        public ?Carbon $lastModified = null,
        public ?string $changeFrequency = null,
        public ?float $priority = null,
        public ?array $alternatives = null
    ) {
    }

    public function __clone()
    {
        $this->lastModified = $this->lastModified?->copy();
    }

    public function withLocation(string $location): static
    {
        $url = clone $this;
        $url->location = $location;

        return $url;
    }

    /**
     * @param Alternative[]|null $alternatives
     */
    public function withAlternatives(?array $alternatives): static
    {
        $url = clone $this;
        $url->alternatives = $alternatives;

        return $url;
    }
}
