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

namespace FoF\Sitemap\Tests\Unit\Sitemap;

use Carbon\Carbon;
use Flarum\Settings\OverrideSettingsRepository;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Settings\UninstalledSettingsRepository;
use Flarum\Testing\unit\TestCase;
use FoF\Sitemap\Exceptions\SetLimitReachedException;
use FoF\Sitemap\Exceptions\SetSizeLimitReachedException;
use FoF\Sitemap\Sitemap\Alternative;
use FoF\Sitemap\Sitemap\Url;
use FoF\Sitemap\Sitemap\UrlSet;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\Test;

class UrlSetTest extends TestCase
{
    public const LIMIT = 1000;

    /**
     * toXml() of a set without URLs.
     */
    private const ENVELOPE = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'
        .'</urlset>'."\n";

    protected function setUp(): void
    {
        parent::setUp();

        Container::setInstance(new Container());
        $this->useSettings([]);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    #[Test]
    public function url_is_accepted_up_to_the_exact_size_limit_and_rejected_one_byte_over()
    {
        $set = $this->limitedSet();
        $set->add($this->plainUrl(300));

        try {
            $set->add($this->plainUrl(self::LIMIT - strlen(self::ENVELOPE) - 300 + 1));
            $this->fail('Expected '.SetSizeLimitReachedException::class);
        } catch (SetSizeLimitReachedException) {
        }
        $this->assertCount(1, $set->urls);

        $set->add($this->plainUrl(self::LIMIT - strlen(self::ENVELOPE) - 300));

        $this->assertCount(2, $set->urls);
        $this->assertSame(self::LIMIT, strlen($set->toXml()));
    }

    #[Test]
    public function url_with_every_element_writes_alternates_last_and_can_fill_the_set_exactly()
    {
        $this->renderAllElements();

        $location = 'https://example.com/d/1';
        $start = '<url><loc>'.$location.'</loc>'
            .'<lastmod>2023-01-01T00:00:00+00:00</lastmod><changefreq>daily</changefreq><priority>0.5</priority>'
            .'<xhtml:link rel="alternate" hreflang="a" href="https://example.com/a/d/1"/>'
            .'<xhtml:link rel="alternate" hreflang="b" href="https://example.com/b/d/1-über-日本語';
        $end = '"/></url>';
        $padding = str_repeat('a', self::LIMIT - strlen(self::ENVELOPE) - strlen($start.$end));
        $url = fn (string $padding) => new Url($location, Carbon::create(2023, 1, 1, 0, 0, 0, 'UTC'), 'daily', 0.5, [
            new Alternative('a', 'https://example.com/a/d/1'),
            new Alternative('b', 'https://example.com/b/d/1-über-日本語'.$padding),
        ]);

        $fitting = $this->limitedSet();
        $fitting->add($url($padding));
        $this->assertSame(str_replace('</urlset>', $start.$padding.$end.'</urlset>', self::ENVELOPE), $fitting->toXml());

        $this->expectException(SetSizeLimitReachedException::class);
        $this->limitedSet()->add($url($padding.'a'));
    }

    #[Test]
    public function url_larger_than_the_size_limit_is_rejected_even_by_an_empty_set_naming_its_shortened_location()
    {
        $set = $this->limitedSet();

        try {
            $set->add($this->plainUrl(self::LIMIT));
            $this->fail('Expected '.SetSizeLimitReachedException::class);
        } catch (SetSizeLimitReachedException $e) {
            $this->assertSame('Sitemap URL https://example.com/'.str_repeat('a', 80).'... (1000 bytes) does not fit in a set of 1000 bytes', $e->getMessage());
        }

        $this->assertSame([], $set->urls);
    }

    #[Test]
    public function set_whose_urls_were_cleared_accepts_urls_up_to_the_full_size_limit_again()
    {
        $set = $this->limitedSet();
        $set->add($this->plainUrl(self::LIMIT - strlen(self::ENVELOPE)));

        $set->urls = [];
        $set->add($this->plainUrl(self::LIMIT - strlen(self::ENVELOPE)));

        $this->assertCount(1, $set->urls);
    }

    #[Test]
    public function url_count_limit_still_throws_set_limit_reached_exception()
    {
        $set = new class() extends UrlSet {
            public const AMOUNT_LIMIT = 2;
        };
        $set->add(new Url('https://example.com/1'));
        $set->add(new Url('https://example.com/2'));

        $this->expectException(SetLimitReachedException::class);
        $set->add(new Url('https://example.com/3'));
    }

    private function limitedSet(): UrlSet
    {
        return new class() extends UrlSet {
            public const SIZE_LIMIT = UrlSetTest::LIMIT;
        };
    }

    /**
     * A URL without optional elements whose <url> entry is $bytes long.
     */
    private function plainUrl(int $bytes): Url
    {
        $prefix = 'https://example.com/';

        return new Url($prefix.str_repeat('a', $bytes - strlen('<url><loc></loc></url>') - strlen($prefix)));
    }

    private function renderAllElements(): void
    {
        $this->useSettings(['fof-sitemap.include_changefreq' => true, 'fof-sitemap.include_priority' => true]);
    }

    private function useSettings(array $overrides): void
    {
        Container::getInstance()->instance(SettingsRepositoryInterface::class, new OverrideSettingsRepository(new UninstalledSettingsRepository(), $overrides));
    }
}
