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

use Flarum\Testing\unit\TestCase;
use FoF\Sitemap\Tests\SitemapSchemaAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The schema the sitemap tests validate against must reject misplaced or unknown xhtml elements.
 */
class SitemapSchemaTest extends TestCase
{
    use SitemapSchemaAssertions;

    private const LOC = '<loc>https://example.com/d/1</loc>';
    private const DATES = '<lastmod>2023-01-01T00:00:00+00:00</lastmod><changefreq>daily</changefreq><priority>0.5</priority>';
    private const LINK = '<xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/d/1"/>';

    #[Test]
    public function alternates_after_priority_validate()
    {
        $this->assertSame([], $this->sitemapSchemaErrors($this->document(self::LOC.self::DATES.self::LINK)));
    }

    public static function invalidUrlEntries(): array
    {
        return [
            'alternate right after loc'   => [self::LOC.self::LINK.self::DATES, "Element '{http://www.sitemaps.org/schemas/sitemap/0.9}lastmod': This element is not expected"],
            'unknown xhtml element'       => [self::LOC.self::DATES.'<xhtml:meta name="x" content="y"/>', "Element '{http://www.w3.org/1999/xhtml}meta': No matching global element declaration"],
            'alternate without hreflang'  => [self::LOC.self::DATES.'<xhtml:link rel="alternate" href="https://example.com/en/d/1"/>', "The attribute 'hreflang' is required"],
            'link with another rel'       => [self::LOC.self::DATES.'<xhtml:link rel="canonical" hreflang="en" href="https://example.com/en/d/1"/>', "The value 'canonical' does not match the fixed value constraint 'alternate'"],
            'hreflang not a language tag' => [self::LOC.self::DATES.'<xhtml:link rel="alternate" hreflang="en_US" href="https://example.com/en/d/1"/>', "'en_US' is not a valid value of the atomic type 'xs:language'"],
        ];
    }

    #[Test]
    #[DataProvider('invalidUrlEntries')]
    public function misplaced_or_unknown_xhtml_elements_fail_validation(string $urlContent, string $expectedError)
    {
        $errors = $this->sitemapSchemaErrors($this->document($urlContent));

        $this->assertNotEmpty(array_filter($errors, fn (string $error) => str_contains($error, $expectedError)), 'Errors: '.implode(', ', $errors));
    }

    private function document(string $urlContent): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'
            .'<url>'.$urlContent.'</url>'
            .'</urlset>';
    }
}
