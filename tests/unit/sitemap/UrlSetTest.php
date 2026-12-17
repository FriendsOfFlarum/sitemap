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
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\unit\TestCase;
use FoF\Sitemap\Exceptions\SetLimitReachedException;
use FoF\Sitemap\Exceptions\SetSizeLimitReachedException;
use FoF\Sitemap\Sitemap\Alternative;
use FoF\Sitemap\Sitemap\Url;
use FoF\Sitemap\Sitemap\UrlSet;
use FoF\Sitemap\Tests\SitemapSchemaAssertions;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\Test;

class UrlSetTest extends TestCase
{
    use SitemapSchemaAssertions;

    public const LIMIT = 1000;

    /**
     * The XML of a set without URLs, as toXml() writes it around the <url> entries.
     */
    private const ENVELOPE = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'
        .'</urlset>'."\n";

    private SettingsRepositoryInterface $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        $container->instance(SettingsRepositoryInterface::class, $this->settings = new class() implements SettingsRepositoryInterface {
            private array $values = [];

            public function all(): array
            {
                return $this->values;
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[$key] ?? $default;
            }

            public function set(string $key, mixed $value): void
            {
                $this->values[$key] = $value;
            }

            public function delete(string $keyLike): void
            {
                unset($this->values[$keyLike]);
            }
        });
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    #[Test]
    public function url_that_fills_the_set_exactly_to_the_size_limit_is_accepted()
    {
        $set = $this->limitedSet();

        $set->add($this->plainUrl(300));
        $set->add($this->plainUrl(self::LIMIT - strlen(self::ENVELOPE) - 300));

        $this->assertCount(2, $set->urls);
        $this->assertSame(self::LIMIT, strlen($set->toXml()));
    }

    #[Test]
    public function url_one_byte_over_the_size_limit_is_rejected_and_the_set_keeps_its_urls()
    {
        $set = $this->limitedSet();
        $set->add($this->plainUrl(300));

        try {
            $set->add($this->plainUrl(self::LIMIT - strlen(self::ENVELOPE) - 300 + 1));
            $this->fail('Expected '.SetSizeLimitReachedException::class);
        } catch (SetSizeLimitReachedException) {
        }

        $this->assertCount(1, $set->urls);
        $this->assertLessThanOrEqual(self::LIMIT, strlen($set->toXml()));
    }

    #[Test]
    public function alternates_count_towards_the_size_limit()
    {
        $location = 'https://example.com/d/1';
        $fixed = '<url><loc>'.$location.'</loc>'
            .'<xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/d/1"/>'
            .'<xhtml:link rel="alternate" hreflang="de" href="https://example.com/de/d/1"/>'
            .'</url>';
        $padding = str_repeat('a', self::LIMIT - strlen(self::ENVELOPE) - strlen($fixed));
        $alternatives = fn (string $padding) => [
            new Alternative('en', 'https://example.com/en/d/1'),
            new Alternative('de', 'https://example.com/de/d/1'.$padding),
        ];

        $fitting = $this->limitedSet();
        $fitting->add(new Url($location, null, null, null, $alternatives($padding)));
        $this->assertSame(self::LIMIT, strlen($fitting->toXml()));

        $this->expectException(SetSizeLimitReachedException::class);
        $this->limitedSet()->add(new Url($location, null, null, null, $alternatives($padding.'a')));
    }

    #[Test]
    public function url_with_every_element_writes_alternates_last_and_can_fill_the_set_exactly()
    {
        $this->settings->set('fof-sitemap.include_changefreq', true);
        $this->settings->set('fof-sitemap.include_priority', true);

        $location = 'https://example.com/d/1';
        $start = '<url><loc>'.$location.'</loc>'
            .'<lastmod>2023-01-01T00:00:00+00:00</lastmod><changefreq>daily</changefreq><priority>0.5</priority>'
            .'<xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/d/1"/>'
            .'<xhtml:link rel="alternate" hreflang="de" href="https://example.com/de/d/1';
        $end = '"/></url>';
        $padding = str_repeat('a', self::LIMIT - strlen(self::ENVELOPE) - strlen($start.$end));
        $url = fn (string $padding) => new Url($location, Carbon::create(2023, 1, 1, 0, 0, 0, 'UTC'), 'daily', 0.5, [
            new Alternative('en', 'https://example.com/en/d/1'),
            new Alternative('de', 'https://example.com/de/d/1'.$padding),
        ]);

        $fitting = $this->limitedSet();
        $fitting->add($url($padding));
        $this->assertSame(str_replace('</urlset>', $start.$padding.$end.'</urlset>', self::ENVELOPE), $fitting->toXml());
        $this->assertValidSitemapXml($fitting->toXml());

        $this->expectException(SetSizeLimitReachedException::class);
        $this->limitedSet()->add($url($padding.'a'));
    }

    #[Test]
    public function non_ascii_locations_and_hrefs_count_as_their_utf8_bytes()
    {
        $location = 'https://example.com/d/1-über-日本語';
        $href = 'https://example.com/de/d/1-über-日本語';
        $fixed = '<url><loc>'.$location.'</loc>'
            .'<xhtml:link rel="alternate" hreflang="de" href="'.$href.'"/>'
            .'</url>';
        $padding = str_repeat('a', self::LIMIT - strlen(self::ENVELOPE) - strlen($fixed));
        $url = fn (string $padding) => new Url($location, null, null, null, [new Alternative('de', $href.$padding)]);

        $fitting = $this->limitedSet();
        $fitting->add($url($padding));
        $this->assertSame(self::LIMIT, strlen($fitting->toXml()));

        $this->expectException(SetSizeLimitReachedException::class);
        $this->limitedSet()->add($url($padding.'a'));
    }

    #[Test]
    public function set_stays_within_the_size_limit_when_changefreq_and_priority_are_rendered()
    {
        $this->settings->set('fof-sitemap.include_changefreq', true);
        $this->settings->set('fof-sitemap.include_priority', true);

        $set = $this->limitedSet();

        try {
            for ($i = 0; $i < 100; $i++) {
                $set->add(new Url("https://example.com/d/$i", Carbon::create(2023, 1, 1), 'daily', 0.5));
            }
            $this->fail('Expected '.SetSizeLimitReachedException::class);
        } catch (SetSizeLimitReachedException) {
        }

        $xml = $set->toXml();
        $this->assertStringContainsString('<changefreq>daily</changefreq><priority>0.5</priority>', $xml);
        $this->assertLessThanOrEqual(self::LIMIT, strlen($xml));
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
    public function size_limit_is_caught_by_code_that_catches_set_limit_reached_exception()
    {
        $this->expectException(SetLimitReachedException::class);

        $this->limitedSet()->add($this->plainUrl(self::LIMIT));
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
}
