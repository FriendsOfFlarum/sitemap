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

namespace FoF\Sitemap\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Sitemap\Extend\Sitemap;
use FoF\Sitemap\Generate\Generator;
use FoF\Sitemap\Resources\Resource;
use FoF\Sitemap\Resources\StaticUrls;
use FoF\Sitemap\Sitemap\Url;
use FoF\Sitemap\Tests\integration\CountingUrlExpander;
use FoF\Sitemap\Tests\integration\LocalizedDiscussionUrlExpander;
use FoF\Sitemap\Tests\integration\XmlSitemapTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use UnexpectedValueException;

class ExpandUrlsTest extends TestCase
{
    use XmlSitemapTestTrait;

    private const DISCUSSION_1 = 'http://localhost/d/1-test-discussion';
    private const DISCUSSION_2 = 'http://localhost/d/2-second-discussion';

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-sitemap');

        $this->prepareDatabase([
            Discussion::class => [
                [
                    'id'             => 1,
                    'title'          => 'Test Discussion',
                    'slug'           => 'test-discussion',
                    'created_at'     => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(),
                    'last_posted_at' => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(),
                    'user_id'        => 1,
                    'first_post_id'  => 1,
                    'comment_count'  => 1,
                    'is_private'     => 0,
                ],
                [
                    'id'             => 2,
                    'title'          => 'Second Discussion',
                    'slug'           => 'second-discussion',
                    'created_at'     => Carbon::createFromDate(2023, 1, 2)->toDateTimeString(),
                    'last_posted_at' => Carbon::createFromDate(2023, 1, 2)->toDateTimeString(),
                    'user_id'        => 1,
                    'first_post_id'  => 2,
                    'comment_count'  => 1,
                    'is_private'     => 0,
                ],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'created_at' => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Test content</p></t>'],
                ['id' => 2, 'discussion_id' => 2, 'created_at' => Carbon::createFromDate(2023, 1, 2)->toDateTimeString(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Test content</p></t>'],
            ],
            User::class => [
                ['id' => 2, 'username' => 'testuser', 'email' => 'test@example.com', 'joined_at' => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(), 'comment_count' => 10],
            ],
        ]);
    }

    #[Test]
    public function without_url_expanders_each_discussion_is_listed_once_without_alternates()
    {
        $bodies = $this->getAllSitemapSetBodies();

        $this->assertEquals([self::DISCUSSION_1, self::DISCUSSION_2], $this->discussionLocations($bodies));

        foreach ($bodies as $body) {
            $this->assertValidSitemapXml($body);
            $this->assertStringNotContainsString('xhtml:link', $body);
        }
    }

    #[Test]
    public function url_expander_receives_url_resource_and_model_and_null_keeps_the_url()
    {
        $calls = [];

        $this->extend(
            (new Sitemap())
                ->expandUrls(function (Url $url, Resource $resource, mixed $model) use (&$calls) {
                    $calls[] = [$url->location, get_class($resource), $model instanceof Discussion ? 'discussion '.$model->id : $model];

                    return null;
                })
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([self::DISCUSSION_1, self::DISCUSSION_2], $this->filterDiscussionUrls($urls));
        $this->assertNotEmpty(array_filter($urls, fn (string $url) => str_contains($url, '/u/testuser')), 'User URLs should be unchanged');
        $this->assertContains([self::DISCUSSION_1, \FoF\Sitemap\Resources\Discussion::class, 'discussion 1'], $calls);
        $this->assertContains([StaticUrls::class, 'default'], array_map(fn (array $call) => [$call[1], $call[2]], $calls));
    }

    #[Test]
    public function url_expander_class_is_resolved_from_container_and_replaces_url_with_localized_urls()
    {
        $this->setting('fof-sitemap-test.locales', 'en,de,fr');

        $this->extend(
            (new Sitemap())
                ->expandUrls(LocalizedDiscussionUrlExpander::class)
        );

        $bodies = $this->getAllSitemapSetBodies();

        $expectedAlternates = [
            ['en', 'http://localhost/en/d/1-test-discussion'],
            ['de', 'http://localhost/de/d/1-test-discussion'],
            ['fr', 'http://localhost/fr/d/1-test-discussion'],
        ];
        $entries = $this->urlEntries($bodies, '/d/1-');

        $this->assertEquals(array_column($expectedAlternates, 1), array_keys($entries));
        foreach ($entries as $location => $alternates) {
            $this->assertEquals($expectedAlternates, $alternates, "Alternates of $location");
        }

        $this->assertEquals([
            'http://localhost/en/d/1-test-discussion',
            'http://localhost/de/d/1-test-discussion',
            'http://localhost/fr/d/1-test-discussion',
            'http://localhost/en/d/2-second-discussion',
            'http://localhost/de/d/2-second-discussion',
            'http://localhost/fr/d/2-second-discussion',
        ], $this->discussionLocations($bodies));

        foreach ($bodies as $body) {
            $this->assertValidSitemapXml($body);

            $dom = new \DOMDocument();
            $dom->loadXML($body);
            $this->assertEquals('http://www.w3.org/1999/xhtml', $dom->documentElement->lookupNamespaceURI('xhtml'));
        }
    }

    #[Test]
    public function url_expander_class_is_constructed_once_for_all_urls_of_a_build()
    {
        CountingUrlExpander::$instances = 0;
        CountingUrlExpander::$invocations = 0;

        $this->extend(
            (new Sitemap())
                ->expandUrls(CountingUrlExpander::class)
        );

        $this->app()->getContainer()->make(Generator::class)->loop();

        $this->assertGreaterThan(2, CountingUrlExpander::$invocations, 'The expander should run for every URL');
        $this->assertSame(1, CountingUrlExpander::$instances);
    }

    #[Test]
    public function url_expander_returning_an_empty_iterable_drops_the_url()
    {
        $this->extend(
            (new Sitemap())
                ->expandUrls(fn (Url $url, Resource $resource, mixed $model) => $model instanceof Discussion && $model->id === 2 ? [] : null)
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([self::DISCUSSION_1], $this->filterDiscussionUrls($urls));
        $this->assertNotEmpty(array_filter($urls, fn (string $url) => str_contains($url, '/u/testuser')), 'User URLs should be unchanged');
    }

    #[Test]
    public function url_expanders_apply_in_registration_order_each_to_the_previous_output()
    {
        $appendSuffixes = fn (string ...$suffixes) => function (Url $url, Resource $resource, mixed $model) use ($suffixes) {
            if (!$model instanceof Discussion) {
                return null;
            }

            foreach ($suffixes as $suffix) {
                yield $url->withLocation($url->location.$suffix);
            }
        };

        $this->extend(
            (new Sitemap())->expandUrls($appendSuffixes('/a1', '/a2')),
            (new Sitemap())->expandUrls($appendSuffixes('/b1', '/b2'))
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([
            'http://localhost/d/1-test-discussion/a1/b1',
            'http://localhost/d/1-test-discussion/a1/b2',
            'http://localhost/d/1-test-discussion/a2/b1',
            'http://localhost/d/1-test-discussion/a2/b2',
        ], array_values(array_filter($urls, fn (string $url) => str_contains($url, '/d/1-'))));
    }

    public static function invalidExpanderResults(): array
    {
        return [
            'a string'                        => ['not urls', 'string'],
            'a single Url, not an iterable'   => [new Url('http://localhost/x'), Url::class],
            'an iterable containing a string' => [['http://localhost/x'], 'iterable containing string'],
        ];
    }

    #[Test]
    #[DataProvider('invalidExpanderResults')]
    public function url_expander_rejects_invalid_return_value(mixed $result, string $type)
    {
        $this->extend(
            (new Sitemap())
                ->expandUrls(fn (Url $url, Resource $resource, mixed $model) => $model instanceof Discussion ? $result : null)
        );

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('A sitemap URL expander must return null or an iterable of '.Url::class.', got '.$type.' (for a URL of '.\FoF\Sitemap\Resources\Discussion::class.')');

        $this->app()->getContainer()->make(Generator::class)->loop();
    }

    /**
     * Return the locations of all discussion URLs, in document order.
     */
    private function discussionLocations(array $bodies): array
    {
        $locations = [];
        foreach ($bodies as $body) {
            $locations = array_merge($locations, $this->getUrlsFromSitemap($body));
        }

        return $this->filterDiscussionUrls($locations);
    }

    private function filterDiscussionUrls(array $urls): array
    {
        return array_values(array_filter($urls, fn (string $url) => str_contains($url, '/d/')));
    }

    /**
     * Return the alternates ([hreflang, href] pairs) of each URL whose location contains $needle, keyed by location.
     */
    private function urlEntries(array $bodies, string $needle): array
    {
        $entries = [];

        foreach ($bodies as $body) {
            $xpath = $this->parseXmlWithNamespace($body);
            $xpath->registerNamespace('xhtml', 'http://www.w3.org/1999/xhtml');

            foreach ($xpath->query('//sm:url') as $urlNode) {
                $location = $xpath->query('sm:loc', $urlNode)->item(0)->textContent;

                if (!str_contains($location, $needle)) {
                    continue;
                }

                $entries[$location] = [];
                foreach ($xpath->query('xhtml:link[@rel="alternate"]', $urlNode) as $link) {
                    $entries[$location][] = [$link->getAttribute('hreflang'), $link->getAttribute('href')];
                }
            }
        }

        return $entries;
    }
}
